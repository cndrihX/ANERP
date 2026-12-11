import { NextRequest, NextResponse } from "next/server";
import { randomBytes } from "node:crypto";
import { db, query } from "@/lib/db";
import { getPlatformUser } from "@/lib/platform-auth";
import { hashPassword } from "@/lib/password";

export const dynamic = "force-dynamic";

export async function GET() {
  const user = await getPlatformUser("companies.read");
  if (!user || user.roleCode !== "super_admin") return NextResponse.json({ error: "Forbidden" }, { status: 403 });
  const result = await query(
    `SELECT c.id::text,c.legal_name,c.display_name,c.registration_number,c.tin,
            c.contact_name,c.contact_email,c.contact_phone,c.country,c.status,c.created_at,
            COALESCE(jsonb_agg(jsonb_build_object('id',b.id,'code',b.branch_code,'name',b.name,'location',b.location,'active',b.is_active)
              ORDER BY b.name) FILTER (WHERE b.id IS NOT NULL),'[]'::jsonb) AS branches
       FROM platform_companies c LEFT JOIN platform_branches b ON b.company_id=c.id
      GROUP BY c.id ORDER BY c.created_at DESC LIMIT 250`,
  );
  return NextResponse.json({ companies: result.rows }, { headers: { "Cache-Control": "no-store" } });
}

export async function POST(request: NextRequest) {
  const user = await getPlatformUser("companies.manage");
  if (!user || user.roleCode !== "super_admin") return NextResponse.json({ error: "Forbidden" }, { status: 403 });
  const bodyValue = await request.json().catch(() => null);
  if (!bodyValue || typeof bodyValue !== "object") return NextResponse.json({ error: "Invalid company." }, { status: 400 });
  const body = bodyValue as Record<string, unknown>;
  const legalName = String(body.legalName || "").trim();
  const displayName = String(body.displayName || legalName).trim();
  const contactName = String(body.contactName || "").trim();
  const contactEmail = String(body.contactEmail || "").trim().toLowerCase();
  const branches = Array.isArray(body.branches) ? body.branches.slice(0,100) : [];
  const country = typeof body.country === "string" && /^[A-Z]{2}$/.test(body.country.toUpperCase()) ? body.country.toUpperCase() : "PG";
  if (!legalName || legalName.length > 200 || !displayName || displayName.length > 200 ||
      !contactName || contactName.length > 160 || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(contactEmail) ||
      branches.length === 0) {
    return NextResponse.json({ error: "Company details and at least one branch are required." }, { status: 422 });
  }
  const cleanBranches = branches.map((entry) => {
    const item = entry && typeof entry === "object" ? entry as Record<string,unknown> : {};
    return { code:String(item.code || "").trim().toUpperCase(),name:String(item.name || "").trim(),location:String(item.location || "").trim() };
  });
  if (cleanBranches.some((b) => !b.code || b.code.length>60 || !b.name || b.name.length>160)) {
    return NextResponse.json({ error: "Each branch needs a unique code and name." }, { status: 422 });
  }
  if (new Set(cleanBranches.map((b)=>b.code)).size !== cleanBranches.length) {
    return NextResponse.json({ error: "Branch codes must be unique within the company." }, { status: 422 });
  }
  const portalEmail = typeof body.portalEmail === "string" ? body.portalEmail.trim().toLowerCase() : contactEmail;
  const portalName = typeof body.portalName === "string" && body.portalName.trim() ? body.portalName.trim() : contactName;
  const suppliedPassword = typeof body.portalPassword === "string" ? body.portalPassword : "";
  const temporaryPassword = suppliedPassword || randomBytes(18).toString("base64url");
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(portalEmail) || temporaryPassword.length < 14 || temporaryPassword.length > 200) {
    return NextResponse.json({ error: "A valid company administrator email and 14-character temporary password are required." }, { status: 422 });
  }

  const client = await db.connect();
  try {
    await client.query("BEGIN");
    const duplicate = await client.query("SELECT id FROM platform_companies WHERE lower(contact_email)=lower($1) AND status <> 'closed' LIMIT 1",[contactEmail]);
    const portalDuplicate = await client.query("SELECT id FROM portal_users WHERE lower(email)=lower($1) LIMIT 1",[portalEmail]);
    if (duplicate.rowCount || portalDuplicate.rowCount) {
      await client.query("ROLLBACK");
      return NextResponse.json({ error: duplicate.rowCount ? "A company with this contact email is already registered." : "This portal email is already used by another company account." }, { status: 409 });
    }
    const created = await client.query(
      `INSERT INTO platform_companies
        (legal_name,display_name,registration_number,tin,contact_name,contact_email,contact_phone,country,status)
       VALUES ($1,$2,$3,$4,$5,$6,$7,$8,'active')
       RETURNING id::text,legal_name,display_name,contact_email,status`,
      [legalName,displayName,body.registrationNumber||null,body.tin||null,contactName,contactEmail,body.contactPhone||null,country],
    );
    const company = created.rows[0];
    const branchRows = [];
    for (const b of cleanBranches) {
      const result = await client.query(
        `INSERT INTO platform_branches (company_id,branch_code,name,location)
         VALUES ($1,$2,$3,$4) RETURNING id::text,branch_code,name`,
        [company.id,b.code,b.name,b.location||null],
      );
      branchRows.push(result.rows[0]);
    }
    const portal = await client.query(
      `INSERT INTO portal_users (company_id,email,display_name,password_hash,role_code)
       VALUES ($1,$2,$3,$4,'company_admin')
       RETURNING id::text,email,display_name,role_code`,
      [company.id,portalEmail,portalName,hashPassword(temporaryPassword)],
    );
    await client.query(
      `INSERT INTO platform_audit_log (actor_platform_user_id,action,resource_type,resource_id,details)
       VALUES ($1,'COMPANY_CREATED','platform_companies',$2,$3::jsonb)`,
      [user.id,company.id,JSON.stringify({branchCount:branchRows.length,portalEmail})],
    );
    await client.query("COMMIT");
    return NextResponse.json({ok:true,company,branches:branchRows,portalUser:portal.rows[0],temporaryPassword: suppliedPassword ? null : temporaryPassword},{status:201,headers:{"Cache-Control":"no-store"}});
  } catch (error) {
    await client.query("ROLLBACK").catch(()=>undefined);
    console.error("ANERP company creation failed:",error);
    return NextResponse.json({error:"Company could not be created."},{status:500});
  } finally {
    client.release();
  }
}
