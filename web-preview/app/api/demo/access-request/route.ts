import { NextRequest,NextResponse } from "next/server";
import { query } from "@/lib/db";
import { verifyTurnstile } from "@/lib/turnstile";

export const dynamic="force-dynamic";

export async function POST(request:NextRequest) {
 const value=await request.json().catch(()=>null);
 if(!value || typeof value!=="object")return NextResponse.json({error:"Invalid evaluation request."},{status:400});
 const body=value as Record<string,unknown>;
 // Quietly accept the form when a bot fills the hidden field.
 if(typeof body.website==="string" && body.website.trim())return NextResponse.json({ok:true,message:"Your request has been received."},{status:202});
 const remoteIp=request.headers.get("cf-connecting-ip")||request.headers.get("x-forwarded-for")?.split(",")[0]?.trim()||null;
 if(!(await verifyTurnstile(body.turnstileToken,remoteIp)))return NextResponse.json({error:"Complete the security check before submitting your request."},{status:403,headers:{"Cache-Control":"no-store"}});
 const companyName=typeof body.companyName==="string"?body.companyName.trim():"";
 const contactName=typeof body.contactName==="string"?body.contactName.trim():"";
 const email=typeof body.email==="string"?body.email.trim().toLowerCase():"";
 const phone=typeof body.phone==="string"?body.phone.trim().slice(0,60):"";
 const requestedRole=String(body.requestedRole||"employee");
 const message=typeof body.message==="string"?body.message.trim().slice(0,1200):"";
 if(!companyName||companyName.length>200||!contactName||contactName.length>160||
    !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)||
    !["owner","employee","viewer"].includes(requestedRole)) {
  return NextResponse.json({error:"Enter your company, contact details and a valid evaluation role."},{status:422});
 }
 const recent=await query<{total:number}>(
  "SELECT COUNT(*)::int AS total FROM evaluation_access_requests WHERE lower(email)=lower($1) AND requested_at>NOW()-INTERVAL '24 hours'",
  [email],
 );
 if((recent.rows[0]?.total||0)>=3)return NextResponse.json({error:"A maximum of three evaluation requests per email is allowed in 24 hours."},{status:429});
 const existing=await query(
  `SELECT id FROM evaluation_access_requests
    WHERE lower(email)=lower($1) AND status='pending'
    LIMIT 1`,
  [email],
 );
 if(existing.rowCount)return NextResponse.json({error:"An evaluation request for this email is already awaiting review."},{status:409});
 const account=await query("SELECT id FROM users WHERE lower(email)=lower($1) LIMIT 1",[email]);
 if(account.rowCount)return NextResponse.json({error:"An evaluation account already exists for this email. Use the evaluation sign-in page or contact ANERP support."},{status:409});

 const result=await query<{id:string}>(
  `INSERT INTO evaluation_access_requests
    (company_name,contact_name,email,phone,requested_role,requested_days,message)
   VALUES ($1,$2,$3,$4,$5,14,$6) RETURNING id::text`,
  [companyName,contactName,email,phone||null,requestedRole,message||null],
 );
 return NextResponse.json({ok:true,requestId:result.rows[0].id,message:"Your evaluation access request has been submitted for ANERP review. This request does not create a live ERP company or cloud subscription."},{status:201,headers:{"Cache-Control":"no-store"}});
}
