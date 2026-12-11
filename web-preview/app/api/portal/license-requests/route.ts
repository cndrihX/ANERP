import { NextRequest,NextResponse } from "next/server";
import { db } from "@/lib/db";
import { getPortalUser } from "@/lib/platform-auth";

export const dynamic="force-dynamic";

function branchCode(name:string,used:Set<string>) {
 const base=name.normalize("NFKD").replace(/[\u0300-\u036f]/g,"").toUpperCase().replace(/[^A-Z0-9]+/g,"-").replace(/^-|-$/g,"").slice(0,45)||"LOCATION";
 let code=base;let suffix=2;
 while(used.has(code.toLowerCase())){const tail="-"+suffix++;code=base.slice(0,55-tail.length)+tail;}
 used.add(code.toLowerCase());return code;
}

export async function POST(request:NextRequest) {
 const user=await getPortalUser();
 if(!user) return NextResponse.json({error:"Sign in to your company portal to request a licence."},{status:401});
 if(!["company_admin","billing"].includes(user.roleCode)) return NextResponse.json({error:"Company administrator or billing access is required."},{status:403});
 const body=await request.json().catch(()=>null);
 if(!body||typeof body!=="object") return NextResponse.json({error:"Invalid company licence request."},{status:400});
 const planCode=String((body as any).planCode||"");
 const raw=Array.isArray((body as any).operatingLocations)?(body as any).operatingLocations:[];
 const names=raw.map((x:unknown)=>String(x||"").trim()).filter(Boolean);
 const message=String((body as any).message||"").trim().slice(0,1500);
 if(!["ova_quarterly","ova_half_year","ova_annual"].includes(planCode)||names.length<1||names.length>100||names.some((x:string)=>x.length>160)) {
  return NextResponse.json({error:"Choose a subscription term and provide between 1 and 100 valid operating locations."},{status:422});
 }
 const unique=new Set(names.map((x:string)=>x.toLocaleLowerCase()));
 if(unique.size!==names.length) return NextResponse.json({error:"Operating location names must be unique."},{status:422});

 const client=await db.connect();
 try{
  await client.query("BEGIN");
  const company=await client.query("SELECT id::text,display_name,status FROM platform_companies WHERE id=$1 FOR UPDATE",[user.companyId]);
  if(!company.rows[0]||company.rows[0].status!=="active"){await client.query("ROLLBACK");return NextResponse.json({error:"Your company account is not active."},{status:403});}
  const plan=await client.query("SELECT code,name,duration_months,active FROM license_plans WHERE code=$1 FOR SHARE",[planCode]);
  if(!plan.rows[0]||!plan.rows[0].active){await client.query("ROLLBACK");return NextResponse.json({error:"The selected subscription term is unavailable."},{status:422});}
  const pending=await client.query("SELECT id::text FROM company_license_requests WHERE company_id=$1 AND status='pending' LIMIT 1 FOR UPDATE",[user.companyId]);
  if(pending.rows[0]){await client.query("ROLLBACK");return NextResponse.json({error:"Your company already has a pending licence request. ANERP must review it before another request can be submitted.",requestId:pending.rows[0].id},{status:409});}

  const current=await client.query("SELECT branch_code,name,location FROM platform_branches WHERE company_id=$1 ORDER BY name FOR UPDATE",[user.companyId]);
  const used=new Set<string>(current.rows.map((x:any)=>String(x.branch_code).toLowerCase()));
  const byName=new Map<string,any>(current.rows.map((x:any)=>[String(x.name).toLowerCase(),x]));
  const covered=[];
  for(const name of names){
   let row=byName.get(name.toLowerCase());
   if(!row){
    const code=branchCode(name,used);
    const inserted=await client.query(
     "INSERT INTO platform_branches(company_id,branch_code,name,is_active) VALUES($1,$2,$3,TRUE) RETURNING branch_code,name,location",
     [user.companyId,code,name]
    );
    row=inserted.rows[0];byName.set(name.toLowerCase(),row);
   }
   covered.push({code:row.branch_code,name:row.name,location:row.location||null});
  }
  const created=await client.query(
   `INSERT INTO company_license_requests(company_id,requested_by_portal_user,plan_code,operating_locations,message)
    VALUES($1,$2,$3,$4::jsonb,$5)
    RETURNING id::text,status,plan_code,operating_locations,created_at`,
   [user.companyId,user.id,planCode,JSON.stringify(covered),message||null]
  );
  await client.query(
   `INSERT INTO platform_audit_log(actor_platform_user_id,action,resource_type,resource_id,details)
    VALUES(NULL,'COMPANY_LICENSE_REQUESTED','company_license_requests',$1,$2::jsonb)`,
   [created.rows[0].id,JSON.stringify({companyId:user.companyId,portalUserId:user.id,planCode,operatingLocationCount:covered.length})]
  );
  await client.query("COMMIT");
  return NextResponse.json({ok:true,request:created.rows[0],message:"Your company licence request has been submitted for review."},{status:201,headers:{"Cache-Control":"no-store"}});
 }catch(error:any){
  await client.query("ROLLBACK").catch(()=>undefined);
  if(error?.code==="23505")return NextResponse.json({error:"Your company already has a pending licence request."},{status:409});
  console.error("Company licence request failed:",error);
  return NextResponse.json({error:"Your company licence request could not be saved."},{status:500});
 }finally{client.release();}
}
