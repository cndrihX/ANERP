import type { MetadataRoute } from "next";
const siteUrl=(process.env.NEXT_PUBLIC_SITE_URL||"https://anerp-preview.vercel.app").replace(/\/+$/,"");
export default function robots():MetadataRoute.Robots{return{rules:{userAgent:"*",allow:"/",disallow:["/api/","/dashboard","/signin"]},sitemap:siteUrl+"/sitemap.xml",host:siteUrl};}
