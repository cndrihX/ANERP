import { createHash } from "node:crypto";
import { NextRequest, NextResponse } from "next/server";
import { query } from "@/lib/db";
import { getPortalUser } from "@/lib/platform-auth";
import { encryptReceipt } from "@/lib/platform-crypto";

export const runtime = "nodejs";
export const dynamic = "force-dynamic";

function detectMime(data: Buffer): string | null {
  if (data.subarray(0,5).toString("ascii") === "%PDF-") return "application/pdf";
  if (data.length >= 8 && data.subarray(0,8).equals(Buffer.from([137,80,78,71,13,10,26,10]))) return "image/png";
  if (data.length >= 3 && data[0] === 0xff && data[1] === 0xd8 && data[2] === 0xff) return "image/jpeg";
  return null;
}

export async function POST(request: NextRequest) {
  const user = await getPortalUser();
  if (!user || !["company_admin","billing"].includes(user.roleCode)) {
    return NextResponse.json({ error: "Company billing administrator access is required." }, { status: 403 });
  }
  const form = await request.formData().catch(() => null);
  if (!form) return NextResponse.json({ error: "Invalid receipt upload." }, { status: 400 });
  const planCode = String(form.get("planCode") || "");
  const reference = String(form.get("reference") || "").trim().slice(0,120);
  const notes = String(form.get("notes") || "").trim().slice(0,1000);
  const file = form.get("receipt");
  if (!["ova_quarterly","ova_half_year","ova_annual"].includes(planCode) ||
      !(file instanceof File) || file.size < 1 || file.size > 5*1024*1024) {
    return NextResponse.json({ error: "Choose a company subscription plan and a receipt PDF/JPG/PNG no larger than 5 MB." }, { status: 422 });
  }
  const plan = await query<{name:string;duration_months:number;price:string|null;currency:string;active:boolean}>(
    "SELECT name,duration_months,price::text,currency,active FROM license_plans WHERE code=$1",[planCode]);
  const selectedPlan = plan.rows[0];
  if (!selectedPlan?.active || selectedPlan.price === null || Number(selectedPlan.price) <= 0) {
    return NextResponse.json({ error: "This plan has not been priced yet. Contact ANERP to obtain a quote before uploading a deposit receipt." }, { status: 409 });
  }
  const pending = await query<{id:string}>(
    "SELECT id::text FROM payment_records WHERE company_id=$1 AND status IN ('pending','pending_review') ORDER BY created_at DESC LIMIT 1",
    [user.companyId],
  );
  if (pending.rows[0]) return NextResponse.json({error:"Your company already has a pending subscription payment. Wait for it to be reviewed before submitting another."},{status:409});

  const raw = Buffer.from(await file.arrayBuffer());
  const mime = detectMime(raw);
  if (!mime) return NextResponse.json({ error: "The receipt file content does not match PDF, JPEG or PNG." }, { status: 415 });
  const cleanName = file.name.replace(/[^A-Za-z0-9._-]/g,"_").slice(0,160) || "deposit-receipt";
  const ciphertext = encryptReceipt(raw.toString("base64"));
  const sha = createHash("sha256").update(raw).digest("hex");
  const amount = Number(selectedPlan.price);

  try {
    const result = await query<{id:string;status:string;amount:string;currency:string}>(
      `INSERT INTO payment_records
         (company_id,plan_code,provider,status,amount,currency,reference,
          receipt_ciphertext,receipt_mime,receipt_filename,receipt_sha256,encryption_version,
          notes,created_by_portal_user)
       VALUES ($1,$2,'bank_deposit','pending_review',$3,$4,$5,$6,$7,$8,$9,1,$10,$11)
       RETURNING id::text,status,amount::text,currency`,
      [user.companyId,planCode,amount,selectedPlan.currency,reference||null,ciphertext,mime,cleanName,sha,notes||null,user.id],
    );
    return NextResponse.json({ok:true,payment:result.rows[0],message:"Receipt submitted for verification. The company-wide subscription will activate after the deposit is approved."},{status:201,headers:{"Cache-Control":"no-store"}});
  } catch (error) {
    console.error("ANERP bank receipt upload failed:",error);
    return NextResponse.json({error:"Receipt upload could not be saved."},{status:500});
  }
}
