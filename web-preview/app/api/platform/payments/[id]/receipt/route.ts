import { NextResponse } from "next/server";
import { query } from "@/lib/db";
import { getPlatformUser } from "@/lib/platform-auth";
import { decryptReceipt } from "@/lib/platform-crypto";

export const dynamic="force-dynamic";

export async function GET(_request:Request,context:{params:Promise<{id:string}>}) {
  const user=await getPlatformUser("payments.read");
  if(!user || user.roleCode!=="super_admin") return NextResponse.json({error:"Forbidden"},{status:403});
  const {id}=await context.params;
  if(!/^[0-9a-f-]{36}$/i.test(id)) return NextResponse.json({error:"Invalid payment id."},{status:400});
  const result=await query<{receipt_ciphertext:Buffer|null;receipt_mime:string|null;receipt_filename:string|null;receipt_sha256:string|null}>(
    "SELECT receipt_ciphertext,receipt_mime,receipt_filename,receipt_sha256 FROM payment_records WHERE id=$1",[id]);
  const row=result.rows[0];
  if(!row?.receipt_ciphertext || !row.receipt_mime) return NextResponse.json({error:"Receipt not found."},{status:404});
  try {
    const raw=Buffer.from(decryptReceipt(row.receipt_ciphertext),"base64");
    const safeName=(row.receipt_filename||"receipt").replace(/[^A-Za-z0-9._-]/g,"_");
    const headers:Record<string,string> = {
      "Content-Type":row.receipt_mime,
      "Content-Disposition":'inline; filename="' + safeName + '"',
      "Cache-Control":"private, no-store",
      "X-Content-Type-Options":"nosniff",
      "Content-Security-Policy":"default-src 'none'; sandbox",
    };
    if(row.receipt_sha256) headers.ETag='"' + row.receipt_sha256 + '"';
    return new NextResponse(new Uint8Array(raw),{headers});
  } catch(error) {
    console.error("ANERP receipt decryption failed:",error);
    return NextResponse.json({error:"Receipt could not be decrypted."},{status:500});
  }
}
