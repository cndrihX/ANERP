import nodemailer from "nodemailer";
import { getPlatformRuntimeSettings } from "@/lib/platform-settings";

export async function sendPlatformTestEmail(recipient: string) {
  const config = await getPlatformRuntimeSettings();
  const smtp = config.smtp;
  if (!smtp.enabled || !smtp.host || !smtp.fromEmail || !smtp.password) {
    throw new Error("Platform SMTP is not enabled or its credentials are incomplete.");
  }
  const transporter = nodemailer.createTransport({
    host: smtp.host,
    port: smtp.port,
    secure: smtp.secure,
    auth: smtp.username ? { user: smtp.username, pass: smtp.password } : undefined,
    connectionTimeout: 8000,
    greetingTimeout: 8000,
    socketTimeout: 12000,
  });
  await transporter.verify();
  await transporter.sendMail({
    from: { name: smtp.fromName || "ANERP", address: smtp.fromEmail },
    to: recipient,
    subject: "ANERP platform SMTP test",
    text: "This is a test message from the ANERP Platform Console. SMTP connectivity and authentication succeeded.",
    html: "<p>This is a test message from the <strong>ANERP Platform Console</strong>.</p><p>SMTP connectivity and authentication succeeded.</p>",
  });
}
