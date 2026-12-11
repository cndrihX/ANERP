import { NextRequest,NextResponse } from "next/server";
import { query } from "@/lib/db";
import { getPlatformUser } from "@/lib/platform-auth";

export const dynamic="force-dynamic";

export async function GET() {
 const user=await getPlatformUser("tickets.read");
 if(!user) return NextResponse.json({error:"Forbidden"},{status:403});
 const result=await query<{value:any}>("SELECT value FROM platform_settings WHERE key='support_hourly_rate'");
 return NextResponse.json({hourlyRate:result.rows[0]?.value||null},{headers:{"Cache-Control":"no-store"}});
}

export async function PUT(request:NextRequest) {
 const user=await getPlatformUser("plans.manage");
 if(!user || user.roleCode!=="super_admin") return NextResponse.json({error:"Only the super-admin can set support pricing."},{status:403});
 const body=await request.json().catch(()=>null);
 const amount=Number(body?.amount);
 const currency=typeof body?.currency==="string"?body.currency.toUpperCase():"PGK";
 if(!Number.isFinite(amount)||amount<=0||amount>1_000_000||!/^[A-Z]{3}$/.test(currency)) return NextResponse.json({error:"Provide a positive hourly amount and ISO currency."},{status:422});
 const value={amount,currency};
 await query(
  `INSERT INTO platform_settings (key,value,updated_by,updated_at)
   VALUES ('support_hourly_rate',$1::jsonb,$2,NOW())
   ON CONFLICT (key) DO UPDATE SET value=EXCLUDED.value,updated_by=EXCLUDED.updated_by,updated_at=NOW()`,
  [JSON.stringify(value),user.id],
 );
 await query(
  `INSERT INTO platform_audit_log (actor_platform_user_id,action,resource_type,details)
   VALUES ($1,'SUPPORT_HOURLY_RATE_UPDATED','platform_settings',$2::jsonb)`,
  [user.id,JSON.stringify(value)],
 );
 return NextResponse.json({ok:true,hourlyRate:value},{headers:{"Cache-Control":"no-store"}});
}
