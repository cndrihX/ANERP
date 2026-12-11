import type { MetadataRoute } from "next";
const siteUrl=(process.env.NEXT_PUBLIC_SITE_URL||"https://anerp-preview.vercel.app").replace(/\/+$/,"");
export default function sitemap():MetadataRoute.Sitemap{const lastModified=new Date();return[{url:siteUrl,lastModified,changeFrequency:"weekly",priority:1},{url:siteUrl+"/about",lastModified,changeFrequency:"monthly",priority:0.75}];}
