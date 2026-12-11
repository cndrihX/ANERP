import type { Metadata } from "next";
import Script from "next/script";
import { DeveloperBanner } from "@/components/DeveloperBanner";
import { RuntimeSiteBanner } from "@/components/RuntimeSiteBanner";
import { VisitorTracker } from "@/components/VisitorTracker";
import "./globals.css";

const siteUrl = (process.env.NEXT_PUBLIC_SITE_URL || "https://anerp-preview.vercel.app").replace(/\/+$/, "");

export const metadata: Metadata = {
  metadataBase: new URL(siteUrl),
  title: {
    default: "ANERP | ERP Software for Papua New Guinea Businesses",
    template: "%s | ANERP",
  },
  description:
    "ANERP is an on-premises ERP delivered as an OVA for company-owned VMware ESXi servers. The hosted website provides a separate read-only synthetic evaluation; cloud ERP is planned for a future release.",
  applicationName: "ANERP",
  keywords: [
    "ERP Papua New Guinea",
    "business management software PNG",
    "enterprise resource planning",
    "inventory management",
    "procurement management",
    "Human Resources software",
    "payroll PNG",
    "finance and accounting",
    "multi-branch business software",
  ],
  alternates: { canonical: "/" },
  openGraph: {
    type: "website",
    url: siteUrl,
    siteName: "ANERP",
    locale: "en_PG",
    title: "ANERP | ERP Software for Papua New Guinea Businesses",
    description: "Connect finance, inventory, procurement, Human Resources, payroll and reporting in one business platform.",
  },
  twitter: {
    card: "summary",
    title: "ANERP | ERP Software for Papua New Guinea Businesses",
    description: "A connected enterprise resource planning platform for Papua New Guinea businesses.",
  },
  robots: {
    index: true,
    follow: true,
    googleBot: {
      index: true,
      follow: true,
      "max-image-preview": "large",
      "max-snippet": -1,
      "max-video-preview": -1,
    },
  },
};

export default function RootLayout({ children }: Readonly<{ children: React.ReactNode }>) {
  return (
    <html lang="en" data-theme="light" style={{ colorScheme: "light" }}>
      <head>

        <Script id="anerp-structured-data" type="application/ld+json" strategy="beforeInteractive">
          {JSON.stringify({
            "@context": "https://schema.org",
            "@graph": [
              {
                "@type": "WebSite",
                "@id": siteUrl + "/#website",
                name: "ANERP",
                url: siteUrl,
                inLanguage: "en-PG",
              },
              {
                "@type": "SoftwareApplication",
                "@id": siteUrl + "/#software",
                name: "ANERP",
                applicationCategory: "BusinessApplication",
                operatingSystem: "VMware ESXi (on-premises OVA appliance)",
                url: siteUrl,
                description: "On-premises OVA enterprise resource planning for finance, inventory, procurement, Human Resources, payroll and reporting in Papua New Guinea.",
                creator: {
                  "@type": "Person",
                  name: "Casper Ndrih",
                  url: "https://casper-cv.vercel.app",
                  sameAs: "https://linkedin.com/in/c-ndrih",
                },
              },
            ],
          })}
        </Script>
        </head>
      <body className="antialiased">
        <VisitorTracker />
        <RuntimeSiteBanner />
        <DeveloperBanner />
        {children}
      </body>
    </html>
  );
}
