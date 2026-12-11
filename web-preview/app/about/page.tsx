import type { Metadata } from "next";
import Image from "next/image";
import Link from "next/link";
import {
  ArrowRight, ArrowUpRight, Boxes, Building2, Calculator, CalendarDays, ChartNoAxesCombined,
  CheckCircle2, ClipboardCheck, Database, FileText, LockKeyhole,
  ShieldCheck, Users, Wallet, Workflow,
} from "lucide-react";

export const metadata: Metadata = {
  title: "About ANERP",
  description: "Discover ANERP, a connected ERP platform for finance, inventory, procurement, Human Resources, payroll and reporting in Papua New Guinea.",
  alternates: { canonical: "/about" },
  openGraph: { title: "About ANERP", description: "A connected enterprise platform for Papua New Guinea businesses.", url: "/about", type: "article" },
};

const modules = [
  { icon: Building2, title: "Company, branches and access", text: "Organise work around companies, memberships, roles and branch assignments. Access is scoped to the active company, with permissions guiding what each user can view or approve.", items: ["Company and branch organisation", "Role-based access", "Controlled access to business information"] },
  { icon: Boxes, title: "Inventory and procurement", text: "Maintain product and supplier records, warehouses, stock movements and transfers. Purchase orders and goods receiving connect purchasing activity to stock records.", items: ["Products, suppliers and warehouses", "Stock ledger and transfers", "Purchase orders and goods receipt"] },
  { icon: Wallet, title: "Finance and accounting", text: "Work from a company chart of accounts with balanced double-entry journals, supplier bills, customer invoices, bank transactions and reconciliation workflows.", items: ["PGK-oriented chart of accounts", "Independent posting approvals", "Bank transaction reconciliation"] },
  { icon: Users, title: "Human Resources (HR)", text: "Manage the employee information and day-to-day HR records for each company, including employee details, branch and department assignments, job titles, attendance and leave administration.", items: ["Employee directory and employment details", "Branch, department and job-title records", "Attendance, leave requests and HR approvals"] },
  { icon: Calculator, title: "Payroll", text: "Prepare payroll runs from employee and pay information, send them through independent review and approval, and make payslips available after approval. Payroll workflows include Papua New Guinea PAYE and superannuation calculations.", items: ["Draft payroll runs and maker-checker approval", "Payslips after approval", "PNG PAYE and superannuation calculation foundations"] },
  { icon: ChartNoAxesCombined, title: "Reporting and analytics", text: "Bring posted accounting activity, approved payroll and inventory movements into company-scoped management reports, with CSV export for supported reports.", items: ["Trial balance and financial reports", "Receivables and payables ageing", "Payroll and inventory reports"] },
  { icon: ShieldCheck, title: "Controls and auditability", text: "Help teams work responsibly with clear permissions, appropriate review steps and traceable business activity.", items: ["Role-based access", "Approval workflows", "Business activity history"] },
];

const flow = [
  { icon: FileText, title: "Record the work", text: "Capture purchasing, stock, finance, HR and payroll activity in the relevant company and branch." },
  { icon: ClipboardCheck, title: "Apply controls", text: "Use permissions, validations and independent approvals for sensitive actions." },
  { icon: Database, title: "Keep connected records", text: "Link operational activity with ledgers, source documents and audit history." },
  { icon: ChartNoAxesCombined, title: "Review the picture", text: "Use reports to understand balances, movements and approved activity." },
];

export default function AboutPage() {
  return (
    <main className="marketing-root about-page relative isolate min-h-screen overflow-hidden bg-[#070809] text-white">
      <header className="marketing-header sticky top-0 z-50">
        <div className="mx-auto flex h-14 max-w-[1440px] items-center justify-between gap-3 px-4 sm:px-6 lg:px-10">
          <Link href="/" aria-label="ANERP home" className="group flex shrink-0 items-center gap-2.5">
            <Image src="/anerplogo.svg" alt="" width={32} height={32} priority className="h-8 w-8 shrink-0 object-contain brightness-0 invert transition group-hover:scale-[1.04]" />
            <span className="block">
              <span className="block text-[16px] font-semibold tracking-[-.045em] text-white">ANERP</span>
              <span className="mt-0.5 hidden text-[8px] font-semibold uppercase tracking-[.2em] text-slate-500 sm:block">Business platform</span>
            </span>
          </Link>
          <nav aria-label="About navigation" className="hidden items-center gap-6 text-[12px] font-medium text-slate-400 lg:flex">
            <Link href="/" className="transition-colors hover:text-white">Home</Link>
            <a href="#platform" className="transition-colors hover:text-white">Platform</a>
            <a href="#developer" className="transition-colors hover:text-white">Developer</a>
          </nav>
          <div className="flex shrink-0 items-center gap-2">
            <Link href="/" className="hidden rounded-full px-3.5 py-2 text-[11px] font-semibold text-slate-300 transition hover:bg-white/[.06] hover:text-white sm:inline-flex">Back home</Link>
            <Link href="/signin" data-anerp-event="workspace_open" className="inline-flex min-h-9 items-center gap-1.5 rounded-full bg-blue-600 px-4 text-[11px] font-semibold text-white transition hover:bg-blue-500">Workspace <ArrowUpRight className="h-3.5 w-3.5" /></Link>
          </div>
        </div>
      </header>

      <section className="about-hero relative overflow-hidden px-5 pb-20 pt-20 sm:px-8 sm:pb-24 sm:pt-28 lg:px-12">
        <div className="pointer-events-none absolute inset-x-0 top-0 mx-auto h-[440px] max-w-[1100px] rounded-full bg-blue-500/[.08] blur-[120px]" />
        <div className="relative mx-auto max-w-[1120px]">
          <p className="marketing-eyebrow">About ANERP</p>
          <h1 className="marketing-hero-title about-page-title mt-6 max-w-[980px]">Business operations,<span className="block text-slate-400">connected around one company view.</span></h1>
          <p className="mt-7 max-w-[780px] text-[15px] leading-7 text-slate-400 sm:text-[18px] sm:leading-8">ANERP is a multi-company enterprise resource planning platform for businesses in Papua New Guinea. It brings the records and processes behind stock, purchasing, finance, Human Resources (HR), payroll and reporting into a connected operating system.</p>
          <div className="mt-9 flex flex-wrap gap-3">
            <Link href="/signin" data-anerp-event="workspace_open" className="inline-flex min-h-11 items-center gap-2 rounded-full bg-blue-600 px-5 text-[12px] font-semibold text-white transition hover:-translate-y-0.5 hover:bg-blue-500">Explore the workspace <ArrowRight className="h-4 w-4" /></Link>
            <a href="#platform" data-anerp-event="platform_explore" className="inline-flex min-h-11 items-center gap-2 rounded-full border border-white/15 px-5 text-[12px] font-semibold text-slate-200 transition hover:bg-white/[.05]">Understand the system</a>
          </div>
          <div className="mt-12 grid gap-3 sm:grid-cols-3">
            <div className="about-metric-card"><span className="about-metric-value">Multi-company</span><span className="about-metric-label">Company and branch-aware foundation</span></div>
            <div className="about-metric-card"><span className="about-metric-value">PGK · PG</span><span className="about-metric-label">Papua New Guinea business defaults</span></div>
            <div className="about-metric-card"><span className="about-metric-value">Connected modules</span><span className="about-metric-label">Operational records, controls and reports</span></div>
          </div>
        </div>
      </section>

      <section id="platform" className="about-section border-y border-white/[.08] bg-[#0b0c0e] px-5 py-20 sm:px-8 sm:py-24 lg:px-12">
        <div className="mx-auto max-w-[1440px]">
          <div className="max-w-[760px]">
            <p className="marketing-eyebrow">What the system brings together</p>
            <h2 className="marketing-section-title mt-5">Core business functions, working from shared records.</h2>
            <p className="mt-5 text-[14px] leading-7 text-slate-400 sm:text-[16px] sm:leading-8">Instead of treating each department as a separate island, ANERP is designed to connect source documents, approvals, stock and financial records so teams can follow work from its origin through to its reported outcome.</p>
          </div>
          <div className="mt-12 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            {modules.map(({icon:Icon,title,text,items}) => (
              <article key={title} className="about-module-card group rounded-[22px] border border-white/[.09] bg-[#101114] p-6 transition duration-300 hover:-translate-y-1 sm:p-7">
                <span className="about-module-icon grid h-11 w-11 place-items-center rounded-[14px] border border-blue-400/15 bg-blue-500/[.1] text-blue-300"><Icon className="h-5 w-5" /></span>
                <h3 className="mt-7 text-[17px] font-semibold tracking-[-.035em] text-white">{title}</h3>
                <p className="mt-3 text-[12px] leading-6 text-slate-400 sm:text-[13px]">{text}</p>
                <ul className="mt-5 space-y-2.5">
                  {items.map(item => <li key={item} className="flex items-start gap-2 text-[11px] leading-5 text-slate-300"><CheckCircle2 className="mt-0.5 h-3.5 w-3.5 shrink-0 text-blue-400" /><span>{item}</span></li>)}
                </ul>
              </article>
            ))}
          </div>
        </div>
      </section>

      <section className="about-section px-5 py-20 sm:px-8 sm:py-24 lg:px-12">
        <div className="mx-auto max-w-[1440px]">
          <div className="max-w-[760px]">
            <p className="marketing-eyebrow">How the pieces connect</p>
            <h2 className="marketing-section-title mt-5">From everyday activity to a clearer business picture.</h2>
          </div>
          <div className="mt-12 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            {flow.map(({icon:Icon,title,text},i)=>(
              <article className="about-flow-card" key={title}>
                <div className="flex items-center justify-between"><span className="about-flow-icon"><Icon className="h-5 w-5"/></span><span className="about-flow-number">0{i+1}</span></div>
                <h3 className="mt-8 text-[15px] font-semibold text-white">{title}</h3>
                <p className="mt-3 text-[12px] leading-6 text-slate-400">{text}</p>
              </article>
            ))}
          </div>
        </div>
      </section>

      <section className="about-section border-y border-white/[.08] bg-[#0b0c0e] px-5 py-20 sm:px-8 sm:py-24 lg:px-12">
        <div className="mx-auto grid max-w-[1320px] gap-8 lg:grid-cols-2">
          <div>
            <p className="marketing-eyebrow">Built with PNG in mind</p>
            <h2 className="marketing-section-title mt-5">Local operating context matters.</h2>
            <p className="mt-5 text-[14px] leading-7 text-slate-400">ANERP is designed around Papua New Guinea business context, including PGK currency, English and the Pacific/Port_Moresby time zone. HR and payroll workflows account for local PAYE and superannuation requirements, with settings that businesses can review for their own circumstances.</p>
            <div className="mt-7 flex flex-wrap gap-2"><span className="about-tag">PGK currency</span><span className="about-tag">Pacific/Port_Moresby</span><span className="about-tag">Company and branch context</span></div>
          </div>
          <div className="about-note-panel">
            <div className="flex items-center gap-2"><ShieldCheck className="h-5 w-5 text-blue-400"/><h3 className="text-[15px] font-semibold text-white">Controls are part of the workflow</h3></div>
            <p className="mt-3 text-[12px] leading-6 text-slate-400">ANERP is designed to help organisations protect business information, define responsibilities, review important actions and maintain accountability across teams and branches.</p>
            <div className="about-note-divider"/>
            <p className="text-[11px] leading-5 text-slate-500">Security and accountability are important parts of a dependable business platform. Organisations can align access and approval practices with their own policies and operating requirements.</p>
          </div>
        </div>
      </section>



      <section className="about-section border-y border-white/[.08] bg-[#0b0c0e] px-5 py-20 sm:px-8 sm:py-24 lg:px-12">
        <div className="mx-auto max-w-[1320px]">
          <div className="max-w-[800px]">
            <p className="marketing-eyebrow">The public preview</p>
            <h2 className="marketing-section-title mt-5">A safe way to explore the interface.</h2>
            <p className="mt-5 text-[14px] leading-7 text-slate-400">The public demonstration workspace contains sample company, branch, employee, supplier, inventory and document records. It is designed for visitors to explore the interface and understand how the main business workflows fit together.</p>
          </div>
          <div className="about-preview-note mt-8 flex flex-col gap-3 sm:flex-row sm:items-start">
            <LockKeyhole className="mt-0.5 h-5 w-5 shrink-0 text-blue-400"/>
            <div><h3 className="text-[13px] font-semibold text-white">Demo data is not live business data</h3><p className="mt-2 text-[12px] leading-6 text-slate-400">The demonstration uses sample information for evaluation. Visitors should not enter confidential or real company information into the public preview.</p></div>
          </div>
        </div>
      </section>

      <section id="developer" className="about-section px-5 py-20 sm:px-8 sm:py-24 lg:px-12">
        <div className="mx-auto grid max-w-[1320px] items-center gap-10 lg:grid-cols-[.85fr_1.15fr]">
          <div>
            <p className="marketing-eyebrow">The person behind the project</p>
            <h2 className="marketing-section-title mt-5">Built by Casper Ndrih.</h2>
            <p className="mt-5 text-[14px] leading-7 text-slate-400">ANERP is developed by Casper Ndrih, a software developer working across web and mobile applications, business systems, integrations and IT infrastructure. The project brings that experience into a practical ERP platform shaped around the operational needs of businesses in Papua New Guinea.</p>
          </div>
          <div className="about-developer-panel">
            <div className="flex flex-col gap-5 sm:flex-row sm:items-center">
              <Image src="/anerplogo.svg" alt="ANERP geometric mark" width={64} height={64} className="about-developer-logo h-16 w-16 object-contain"/>
              <div className="min-w-0">
                <p className="text-[10px] font-semibold uppercase tracking-[.18em] text-blue-400">Project developer</p>
                <h3 className="mt-1 text-[22px] font-semibold tracking-[-.04em] text-white">Casper Ndrih</h3>
                <p className="mt-1 text-[12px] text-slate-400">ANERP · Software development and systems</p>
              </div>
            </div>
            <div className="mt-7 flex flex-wrap gap-3">
              <Link href="https://linkedin.com/in/c-ndrih" target="_blank" rel="noreferrer" data-anerp-event="developer_contact" className="inline-flex min-h-10 items-center gap-2 rounded-full bg-[#2b2f36] px-4 text-[11px] font-semibold text-white transition hover:bg-[#3b414b]">Connect on LinkedIn <ArrowUpRight className="h-3.5 w-3.5"/></Link>
              <Link href="https://casper-cv.vercel.app" target="_blank" rel="noreferrer" data-anerp-event="developer_profile" className="inline-flex min-h-10 items-center gap-2 rounded-full bg-blue-600 px-4 text-[11px] font-semibold text-white transition hover:bg-blue-500">View developer profile <ArrowUpRight className="h-3.5 w-3.5"/></Link>
            </div>
          </div>
        </div>
      </section>

      <section className="marketing-bottom-cta relative overflow-hidden py-16 sm:py-20">
        <div className="mx-auto max-w-[1180px] px-5 sm:px-8">
          <div className="about-cta-panel relative overflow-hidden rounded-[28px] border border-white/[.12] bg-[#111317] px-7 py-12 text-center sm:px-12 sm:py-16">
            <p className="marketing-eyebrow">Take the next step</p>
            <h2 className="marketing-section-title mx-auto mt-5 max-w-[760px]">See how the connected workspace is taking shape.</h2>
            <p className="mx-auto mt-5 max-w-[600px] text-[13px] leading-7 text-slate-400">Explore the ANERP demonstration workspace, or learn more about the developer behind the platform.</p>
            <div className="mt-8 flex flex-wrap justify-center gap-3">
              <Link href="/signin" className="inline-flex min-h-11 items-center gap-2 rounded-full bg-blue-600 px-5 text-[12px] font-semibold text-white transition hover:bg-blue-500">Explore workspace <ArrowRight className="h-4 w-4"/></Link>
              <Link href="https://casper-cv.vercel.app" target="_blank" rel="noreferrer" className="inline-flex min-h-11 items-center gap-2 rounded-full bg-[#2b2f36] px-5 text-[12px] font-semibold text-white transition hover:bg-[#3b414b]">Hire the developer <ArrowUpRight className="h-4 w-4"/></Link>
            </div>
          </div>
        </div>
      </section>

      <footer className="marketing-footer border-t border-white/[.09] bg-[#050607]">
        <div className="mx-auto max-w-[1440px] px-5 pb-8 pt-12 sm:px-8 lg:px-12">
          <div className="flex flex-col justify-between gap-7 border-b border-white/[.08] pb-8 sm:flex-row sm:items-center">
            <Link href="/" className="inline-flex items-center gap-3">
              <Image src="/anerplogo.svg" alt="" width={36} height={36} className="h-9 w-9 shrink-0 object-contain brightness-0 invert"/>
              <span className="text-[16px] font-semibold tracking-[-.045em] text-white">ANERP</span>
            </Link>
            <nav aria-label="Footer navigation" className="flex flex-wrap gap-x-6 gap-y-3 text-[11px] text-slate-400">
              <Link href="/" className="transition hover:text-white">Home</Link>
              <Link href="/about" className="transition hover:text-white">About ANERP</Link>
              <Link href="/signin" className="transition hover:text-white">Workspace</Link>
              <Link href="https://linkedin.com/in/c-ndrih" target="_blank" rel="noreferrer" className="transition hover:text-white">Developer LinkedIn</Link>
            </nav>
          </div>
          <div className="flex flex-col justify-between gap-3 pt-6 text-[10px] text-slate-500 sm:flex-row sm:items-center">
            <span>© {new Date().getFullYear()} ANERP · Advanced Network Enterprise Resource Planning</span>
            <span>Made for connected business operations in Papua New Guinea</span>
          </div>
        </div>
      </footer>
    </main>
  );
}
