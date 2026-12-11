import Link from "next/link";
import Image from "next/image";
import {
  ArrowDown, ArrowRight, ArrowUpRight, Boxes, Building2, CheckCircle2,
  ChevronRight, CircleDot, ShieldCheck, Sparkles, Users, Wallet, Workflow,
} from "lucide-react";
import { CapabilityCarousel } from "@/components/CapabilityCarousel";
import { LicensePlans } from "@/components/LicensePlans";
const capabilities = [
  {
    icon: Boxes,
    number: "01",
    title: "Inventory with context",
    text: "See products, warehouse balances, stock movements and branch-level availability together.",
  },
  {
    icon: Workflow,
    number: "02",
    title: "Connected procurement",
    text: "Follow the path from purchase orders and receipts through supplier bills and landed costs.",
  },
  {
    icon: Wallet,
    number: "03",
    title: "Finance in view",
    text: "Bring customer balances, supplier commitments and operating reports into one picture.",
  },
  {
    icon: Users,
    number: "04",
    title: "HR & Payroll",
    text: "Manage employee records, attendance, leave, payroll runs and payslips in a connected company workspace.",
  },
];

export default function HomePage() {
  return (
    <main className="marketing-root relative isolate min-h-screen overflow-hidden bg-[#070809] text-white">
      <header className="marketing-header sticky top-0 z-50">
        <div className="mx-auto flex h-14 max-w-[1440px] items-center justify-between gap-3 px-4 sm:px-6 lg:px-10">
          <Link href="/" aria-label="ANERP home" className="group flex shrink-0 items-center gap-2.5">
            <Image src="/anerplogo.svg" alt="" width={32} height={32} priority className="h-8 w-8 shrink-0 object-contain brightness-0 invert transition group-hover:scale-[1.04]" />
            <span className="block">
              <span className="block text-[16px] font-semibold tracking-[-.045em] text-white">ANERP</span>
              <span className="mt-0.5 hidden text-[8px] font-semibold uppercase tracking-[.2em] text-slate-500 sm:block">Business platform</span>
            </span>
          </Link>

          <nav aria-label="Main navigation" className="hidden items-center gap-6 text-[12px] font-medium text-slate-400 lg:flex">
            <a href="#platform" className="transition-colors hover:text-white">Platform</a>
            <a href="#licenses" className="transition-colors hover:text-white">Licensing</a>
            <a href="#capabilities" className="transition-colors hover:text-white">Capabilities</a>
            <Link href="/demo/signin" className="transition-colors hover:text-white">Evaluation demo</Link>
            <Link href="/about" className="transition-colors hover:text-white">About ANERP</Link>
          </nav>

          <div className="flex shrink-0 items-center gap-2 sm:gap-3">
            
            <Link
              href="/portal/signin"
              data-anerp-event="login_open" className="inline-flex min-h-9 items-center justify-center rounded-full border border-white/15 px-3.5 text-[11px] font-semibold text-slate-200 transition hover:border-white/30 hover:bg-white/[.06] hover:text-white sm:px-5"
            >
              Client portal
            </Link>
            <Link
              href="/demo/signin"
              data-anerp-event="workspace_open" className="inline-flex min-h-9 items-center justify-center gap-1.5 rounded-full bg-white px-3.5 text-[11px] font-semibold text-[#08090b] transition hover:-translate-y-0.5 hover:bg-blue-50 sm:px-5"
            >
              <span className="hidden sm:inline">Try read-only demo</span><span className="sm:hidden">Demo</span> <ArrowUpRight className="h-3.5 w-3.5" />
            </Link>
          </div>
        </div>
      </header>

      <div className="marketing-hero-stage relative isolate overflow-hidden px-4 py-7 sm:px-6 sm:py-10 lg:px-10 lg:py-12">
        <div className="marketing-hero-network" aria-hidden="true">
          <svg viewBox="0 0 1440 1100" preserveAspectRatio="xMidYMid slice">
            <g className="hero-network-lines" fill="none" strokeLinecap="round">
              <path className="hero-network-line" d="M14 130 142 220 266 126 388 214 510 118 652 210 790 112 920 206 1064 116 1202 212 1422 104" />
              <path className="hero-network-line" d="M-12 450 130 360 262 456 398 340 540 444 678 350 822 458 960 342 1106 450 1260 350 1454 456" />
              <path className="hero-network-line" d="M-20 810 118 704 250 820 390 692 532 810 674 700 816 820 960 694 1106 816 1260 694 1460 814" />
              <path className="hero-network-line" d="M46 20 130 360 118 704 136 1080" />
              <path className="hero-network-line" d="M388 214 398 340 390 692 406 1080" />
              <path className="hero-network-line" d="M790 112 822 458 816 820 842 1100" />
              <path className="hero-network-line" d="M1202 212 1260 350 1260 694 1288 1080" />
              <path className="hero-network-line" d="M1422 104 1454 456 1460 814" />
              <path className="hero-network-line hero-network-line--fine" d="M142 220 130 360 262 456 250 820 406 1080" />
              <path className="hero-network-line hero-network-line--fine" d="M652 210 678 350 960 342 1106 450 1106 816 1288 1080" />
              <path className="hero-network-line hero-network-line--fine" d="M14 130 46 20 M1064 116 1202 212 M960 694 960 342 M674 700 678 350" />
            </g>
            <g className="hero-network-nodes">
              <circle className="hero-network-node hero-network-node--bright" cx="46" cy="20" r="7" />
              <circle className="hero-network-node" cx="142" cy="220" r="5" />
              <circle className="hero-network-node hero-network-node--bright" cx="266" cy="126" r="8" />
              <circle className="hero-network-node" cx="388" cy="214" r="5" />
              <circle className="hero-network-node hero-network-node--bright" cx="510" cy="118" r="7" />
              <circle className="hero-network-node" cx="652" cy="210" r="5" />
              <circle className="hero-network-node hero-network-node--bright" cx="790" cy="112" r="7" />
              <circle className="hero-network-node" cx="920" cy="206" r="5" />
              <circle className="hero-network-node hero-network-node--bright" cx="1064" cy="116" r="8" />
              <circle className="hero-network-node" cx="1202" cy="212" r="5" />
              <circle className="hero-network-node hero-network-node--bright" cx="1422" cy="104" r="7" />
              <circle className="hero-network-node" cx="130" cy="360" r="5" />
              <circle className="hero-network-node hero-network-node--bright" cx="262" cy="456" r="7" />
              <circle className="hero-network-node" cx="398" cy="340" r="5" />
              <circle className="hero-network-node hero-network-node--bright" cx="540" cy="444" r="8" />
              <circle className="hero-network-node" cx="678" cy="350" r="5" />
              <circle className="hero-network-node hero-network-node--bright" cx="822" cy="458" r="7" />
              <circle className="hero-network-node" cx="960" cy="342" r="5" />
              <circle className="hero-network-node hero-network-node--bright" cx="1106" cy="450" r="8" />
              <circle className="hero-network-node" cx="1260" cy="350" r="5" />
              <circle className="hero-network-node hero-network-node--bright" cx="118" cy="704" r="8" />
              <circle className="hero-network-node" cx="250" cy="820" r="5" />
              <circle className="hero-network-node hero-network-node--bright" cx="390" cy="692" r="7" />
              <circle className="hero-network-node" cx="532" cy="810" r="5" />
              <circle className="hero-network-node hero-network-node--bright" cx="674" cy="700" r="8" />
              <circle className="hero-network-node" cx="816" cy="820" r="5" />
              <circle className="hero-network-node hero-network-node--bright" cx="960" cy="694" r="7" />
              <circle className="hero-network-node" cx="1106" cy="816" r="5" />
              <circle className="hero-network-node hero-network-node--bright" cx="1260" cy="694" r="8" />
              <circle className="hero-network-node" cx="136" cy="1080" r="5" />
              <circle className="hero-network-node hero-network-node--bright" cx="406" cy="1080" r="7" />
              <circle className="hero-network-node" cx="842" cy="1100" r="5" />
              <circle className="hero-network-node hero-network-node--bright" cx="1288" cy="1080" r="8" />
            </g>
            <g className="hero-network-ripples">
              <circle className="hero-network-ripple" cx="266" cy="126" r="9" />
              <circle className="hero-network-ripple" cx="790" cy="112" r="9" style={{ animationDelay: "-.7s" }} />
              <circle className="hero-network-ripple" cx="1106" cy="450" r="10" style={{ animationDelay: "-1.3s" }} />
              <circle className="hero-network-ripple" cx="118" cy="704" r="10" style={{ animationDelay: "-.4s" }} />
              <circle className="hero-network-ripple" cx="674" cy="700" r="9" style={{ animationDelay: "-1.7s" }} />
              <circle className="hero-network-ripple" cx="1260" cy="694" r="10" style={{ animationDelay: "-1.1s" }} />
            </g>
            <g className="hero-network-signals">
              <circle className="hero-network-signal" r="4">
                <animateMotion dur="5.2s" repeatCount="indefinite" path="M14 130 L142 220 L266 126 L388 214 L510 118 L652 210 L790 112" />
              </circle>
              <circle className="hero-network-signal hero-network-signal--second" r="3.5">
                <animateMotion dur="6.4s" begin="-2.2s" repeatCount="indefinite" path="M-20 810 L118 704 L250 820 L390 692 L532 810 L674 700 L816 820" />
              </circle>
              <circle className="hero-network-signal hero-network-signal--third" r="3.5">
                <animateMotion dur="5.8s" begin="-1.4s" repeatCount="indefinite" path="M1202 212 L1260 350 L1260 694 L1288 1080" />
              </circle>
            </g>
            <g className="hero-network-glows">
              <circle cx="46" cy="20" r="18" />
              <circle cx="266" cy="126" r="20" />
              <circle cx="790" cy="112" r="18" />
              <circle cx="1106" cy="450" r="22" />
              <circle cx="118" cy="704" r="22" />
              <circle cx="674" cy="700" r="20" />
              <circle cx="1260" cy="694" r="22" />
            </g>
          </svg>
        </div>
        <div className="marketing-hero-card relative z-10 mx-auto max-w-[1240px] overflow-hidden rounded-[30px] sm:rounded-[36px]">
          <section className="marketing-hero relative px-5 pb-14 pt-12 text-center sm:px-8 sm:pb-16 sm:pt-14 lg:px-12 lg:pb-20 lg:pt-16">
        <div className="marketing-reveal mx-auto inline-flex items-center gap-2 rounded-full border border-white/10 bg-white/[.035] px-3.5 py-2 text-[10px] font-semibold uppercase tracking-[.16em] text-slate-300 sm:text-[11px]">
          <span className="relative flex h-2 w-2">
            <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-blue-400 opacity-40" />
            <span className="relative inline-flex h-2 w-2 rounded-full bg-blue-400" />
          </span>
          Enterprise operations, connected
        </div>

        <h1 className="marketing-hero-title marketing-reveal mx-auto mt-8 max-w-[1040px] text-white [animation-delay:90ms]">
          <span className="marketing-hero-shimmer-text" data-shimmer-text="One system.">One system.</span>
          <span className="marketing-hero-highlight block" data-shimmer-text="Your whole business.">Your whole business.</span>
        </h1>

        <p className="marketing-reveal mx-auto mt-7 max-w-[720px] text-[15px] leading-7 text-slate-400 [animation-delay:160ms] sm:text-[18px] sm:leading-8">
          ANERP brings finance, inventory, procurement, sales, HR and payroll into one connected operating picture — built around the needs of businesses in Papua New Guinea.
        </p>

        <div className="marketing-reveal mt-9 flex flex-wrap items-center justify-center gap-3 [animation-delay:230ms]">
          <Link
            href="/demo/signin"
            data-anerp-event="workspace_open" className="inline-flex min-h-12 items-center justify-center gap-2 rounded-full bg-blue-600 px-6 text-[13px] font-semibold text-white shadow-[0_10px_34px_rgba(37,99,235,.22)] transition hover:-translate-y-0.5 hover:bg-blue-500"
          >
            View the read-only demo <ArrowRight className="h-4 w-4" />
          </Link>
          <a
            href="#platform"
            data-anerp-event="platform_explore"
            className="inline-flex min-h-12 items-center justify-center gap-2 rounded-full border border-white/15 px-6 text-[13px] font-semibold text-slate-200 transition hover:border-white/30 hover:bg-white/[.05] hover:text-white"
          >
            See the platform <ArrowDown className="h-4 w-4" />
          </a>
        </div>

        <div className="marketing-reveal mt-8 flex flex-wrap items-center justify-center gap-x-6 gap-y-3 text-[10px] font-medium text-slate-500 [animation-delay:300ms] sm:text-[11px]">
          <span className="inline-flex items-center gap-2"><CheckCircle2 className="h-3.5 w-3.5 text-blue-400" /> Multi-company foundation</span>
          <span className="inline-flex items-center gap-2"><ShieldCheck className="h-3.5 w-3.5 text-blue-400" /> Role-aware access</span>
          <span className="inline-flex items-center gap-2"><CircleDot className="h-3 w-3 text-blue-400" /> PGK and PNG localisation</span>
        </div>


          </section>
        </div>
      </div>

      <section className="marketing-deployment-model border-y border-white/[.08] bg-[#0b0c0e] py-12 sm:py-14">
        <div className="mx-auto grid max-w-[1180px] gap-7 px-5 sm:px-8 lg:grid-cols-[1fr_auto] lg:items-center">
          <div className="max-w-[760px]">
            <p className="marketing-eyebrow">Current deployment model</p>
            <h2 className="mt-3 text-[22px] font-semibold tracking-tight text-white sm:text-[26px]">ANERP runs on your own on-premises server.</h2>
            <p className="mt-3 text-[13px] leading-7 text-slate-400">The production ERP is delivered as an OVA for installation on your own VMware ESXi infrastructure. ANERP does not currently offer a hosted or cloud ERP service. A cloud edition is planned for a future release. The online dashboard is a separate read-only product evaluation using synthetic demonstration data.</p>
          </div>
          <div className="flex flex-wrap gap-2 lg:flex-col">
            <Link href="/demo/signin" className="inline-flex min-h-10 items-center justify-center rounded-full bg-blue-600 px-5 text-[11px] font-semibold text-white hover:bg-blue-500">Open evaluation demo</Link>
            <Link href="/request-access" className="inline-flex min-h-10 items-center justify-center rounded-full border border-white/15 px-5 text-[11px] font-semibold text-slate-200 hover:bg-white/[.05]">Request an OVA licence</Link>
          </div>
        </div>
      </section>

      <div className="marketing-capability-strip border-y border-white/[.08] bg-[#0b0c0e] py-6 sm:py-7">
        <div className="mx-auto flex max-w-[1440px] flex-wrap items-center justify-center gap-3 px-5 sm:gap-4 sm:px-8 lg:px-12" aria-label="ANERP business areas">
          {[
            ["Finance","capability-finance"],
            ["Inventory","capability-inventory"],
            ["Procurement","capability-procurement"],
            ["Sales","capability-sales"],
            ["HR & Payroll","capability-hr"],
            ["Reporting","capability-reporting"],
          ].map(([label,style],index)=>(
            <span key={label} className={`capability-chip ${style}`} style={{animationDelay:`-${index*1.17}s`,animationDuration:`${8.4+(index%3)*1.1}s`}}>
              {label}
            </span>
          ))}
        </div>
      </div>

      <CapabilityCarousel />

      <section id="capabilities" className="marketing-section relative border-y border-white/[.08] bg-[#0b0c0e] py-24 sm:py-28">
        <div className="mx-auto max-w-[1440px] px-5 sm:px-8 lg:px-12">
          <div className="max-w-[720px]">
            <p className="marketing-eyebrow">Designed to work together</p>
            <h2 className="marketing-section-title mt-5">The essentials of running a business, in one place.</h2>
            <p className="mt-6 max-w-[610px] text-[14px] leading-7 text-slate-400 sm:text-[16px] sm:leading-8">
              Replace disconnected views with a connected platform that keeps everyday operations visible, traceable and easier to manage.
            </p>
          </div>

          <div className="marketing-capabilities-panel mt-14 overflow-hidden rounded-[28px] bg-[#111317] p-2 sm:p-3">
            <div className="grid grid-cols-1 sm:grid-cols-2">
              {capabilities.map(({icon:Icon,number,title,text},index)=>(
                <article
                  key={number}
                  className={`marketing-capability-item group flex min-w-0 items-start gap-4 p-5 transition-colors duration-300 hover:bg-white/[.035] sm:p-7 lg:p-8 ${
                    index < 3 ? "border-b border-white/[.08] sm:border-b-0" : ""
                  } ${
                    index % 2 === 0 ? "sm:border-r sm:border-white/[.08]" : ""
                  } ${
                    index < 2 ? "sm:border-b sm:border-white/[.08]" : ""
                  }`}
                >
                  <span className="grid h-11 w-11 shrink-0 place-items-center rounded-[14px] bg-blue-500/[.1] text-blue-300 transition duration-300 group-hover:scale-105 group-hover:bg-blue-500/[.16]">
                    <Icon className="h-5 w-5" />
                  </span>
                  <div className="min-w-0 flex-1">
                    <div className="flex items-center justify-between gap-3">
                      <h3 className="text-[16px] font-semibold tracking-[-.035em] text-white sm:text-[17px]">{title}</h3>
                      <span className="shrink-0 text-[10px] font-semibold tracking-[.18em] text-slate-500">{number}</span>
                    </div>
                    <p className="mt-2 text-[12px] leading-6 text-slate-400">{text}</p>
                  </div>
                </article>
              ))}
            </div>
          </div>
        </div>
      </section>

      <section id="about" className="marketing-about-section relative border-y border-white/[.08] bg-[#0b0c0e] py-24 sm:py-28">
        <div className="mx-auto grid max-w-[1440px] items-center gap-12 px-5 sm:px-8 lg:grid-cols-[1fr_.8fr] lg:px-12">
          <div>
            <p className="marketing-eyebrow">Made for the way PNG businesses operate</p>
            <h2 className="marketing-section-title mt-5 max-w-[760px]">Local operating context. Enterprise-wide visibility.</h2>
            <p className="mt-6 max-w-[620px] text-[14px] leading-7 text-slate-400 sm:text-[16px] sm:leading-8">
              ANERP is being built for multi-branch businesses that need a clearer view across stock, purchasing, finance, HR, payroll and reporting — without losing sight of the detail behind each transaction.
            </p>
            <div className="mt-8 flex flex-wrap gap-3">
              <span className="marketing-chip rounded-full px-4 py-2 text-[11px] font-medium">PGK-aware workflows</span>
              <span className="marketing-chip rounded-full px-4 py-2 text-[11px] font-medium">Branch operations</span>
              <span className="marketing-chip rounded-full px-4 py-2 text-[11px] font-medium">Role-aware access</span>
            </div>
          </div>

          <div className="marketing-about-panel relative overflow-hidden rounded-[24px] border border-white/[.1] bg-[#111317] p-6 sm:p-8">
            <div className="marketing-about-glow absolute -right-20 -top-20 h-56 w-56 rounded-full bg-blue-500/[.09] blur-3xl" />
            <div className="relative">
              <div className="marketing-about-heading flex items-center justify-between border-b border-white/[.08] pb-5">
                <div className="text-[11px] font-semibold uppercase tracking-[.16em] text-slate-400">One company view</div>
                <Building2 className="marketing-about-icon h-4 w-4 text-blue-300" />
              </div>
              <div className="mt-6 space-y-4">
                {["Finance and reporting","Stock and warehouses","Purchasing and suppliers","HR and payroll"].map((item,index)=>(
                  <div key={item} className="flex items-center gap-4">
                    <span className="marketing-about-step grid h-8 w-8 shrink-0 place-items-center rounded-[10px] bg-blue-500/[.1] text-[10px] font-semibold text-blue-300">0{index+1}</span>
                    <span className="flex-1 text-[13px] font-medium text-slate-200">{item}</span>
                    <span className="marketing-about-rule h-px w-8 bg-white/10 sm:w-16" />
                    <CheckCircle2 className="h-4 w-4 text-blue-400" />
                  </div>
                ))}
              </div>
              <div className="marketing-about-principle mt-7 rounded-xl border border-white/[.08] bg-black/25 p-4">
                <p className="text-[10px] font-semibold uppercase tracking-[.14em] text-slate-500">Platform principle</p>
                <p className="mt-2 text-sm leading-6 text-slate-300">One connected view, with detail available when the work calls for it.</p>
              </div>
            </div>
          </div>
        </div>
      </section>

      <LicensePlans />

      <section className="marketing-bottom-cta relative overflow-hidden py-20 sm:py-24">
        <div className="mx-auto max-w-[1180px] px-5 sm:px-8">
          <div className="relative overflow-hidden rounded-[28px] border border-white/[.12] bg-[#111317] px-7 py-12 text-center shadow-[0_28px_90px_rgba(0,0,0,.35)] sm:px-12 sm:py-16">
            <div className="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_at_50%_0%,rgba(37,99,235,.16),transparent_58%)]" />
            <div className="relative">
              <p className="marketing-eyebrow">Take a closer look</p>
              <h2 className="marketing-section-title mx-auto mt-5 max-w-[760px]">Bring the moving parts of your business into view.</h2>
              <p className="mx-auto mt-5 max-w-[580px] text-[13px] leading-7 text-slate-400 sm:text-[15px]">
                Explore the read-only evaluation workspace and see how the on-premises ANERP OVA is organised. It uses synthetic records and is not a hosted ERP service.
              </p>
              <div className="mt-8 flex flex-wrap justify-center gap-3">
                <Link href="/demo/signin" data-anerp-event="workspace_open" className="inline-flex min-h-12 items-center gap-2 rounded-full bg-white px-6 text-[13px] font-semibold text-[#08090b] transition hover:-translate-y-0.5 hover:bg-blue-50">View read-only demo <ArrowUpRight className="h-4 w-4" /></Link>
                <Link href="https://linkedin.com/in/c-ndrih" target="_blank" rel="noreferrer" data-anerp-event="developer_contact" className="inline-flex min-h-12 items-center gap-2 rounded-full border border-white/15 px-6 text-[13px] font-semibold text-slate-200 transition hover:bg-white/[.06]">Contact the developer <ChevronRight className="h-4 w-4" /></Link>
              </div>
            </div>
          </div>
        </div>
      </section>

      <footer className="marketing-footer border-t border-white/[.09] bg-[#050607]">
        <div className="mx-auto max-w-[1440px] px-5 pb-8 pt-14 sm:px-8 sm:pt-16 lg:px-12">
          <div className="grid gap-12 border-b border-white/[.08] pb-12 sm:grid-cols-2 lg:grid-cols-[1.4fr_1fr_1fr_1fr]">
            <div className="max-w-[300px]">
              <Link href="/" className="inline-flex items-center gap-3">
                <Image src="/anerplogo.svg" alt="" width={40} height={40} className="h-10 w-10 shrink-0 object-contain brightness-0 invert" />
                <span className="text-[17px] font-semibold tracking-[-.045em] text-white">ANERP</span>
              </Link>
              <p className="mt-5 text-[12px] leading-6 text-slate-500">A connected enterprise platform for the businesses building Papua New Guinea.</p>
            </div>
            <div>
              <h3 className="text-[10px] font-semibold uppercase tracking-[.18em] text-slate-400">Platform</h3>
              <div className="mt-5 flex flex-col gap-3 text-[12px] text-slate-500">
                <a href="#platform" className="transition hover:text-white">Platform overview</a>
                <a href="#capabilities" className="transition hover:text-white">Capabilities</a>
                <Link href="/demo/signin" className="transition hover:text-white">Read-only evaluation</Link>
                <Link href="/portal/signin" className="transition hover:text-white">Client portal sign in</Link>
              </div>
            </div>
            <div>
              <h3 className="text-[10px] font-semibold uppercase tracking-[.18em] text-slate-400">Company</h3>
              <div className="mt-5 flex flex-col gap-3 text-[12px] text-slate-500">
                <Link href="/about" className="transition hover:text-white">About ANERP</Link>
                <a href="https://linkedin.com/in/c-ndrih" target="_blank" rel="noreferrer" className="transition hover:text-white">Developer LinkedIn</a>
                <a href="https://casper-cv.vercel.app" target="_blank" rel="noreferrer" className="transition hover:text-white">Hire the developer</a>
              </div>
            </div>
            <div>
              <h3 className="text-[10px] font-semibold uppercase tracking-[.18em] text-slate-400">Explore</h3>
              <div className="mt-5 flex flex-col gap-3 text-[12px] text-slate-500">
                <Link href="/demo/request-access" className="transition hover:text-white">Request evaluation access</Link>
                <a href="#platform" className="transition hover:text-white">How it works</a>
                <Link href="/portal/signin" className="transition hover:text-white">Customer licence portal</Link>
              </div>
            </div>
          </div>
          <div className="flex flex-col justify-between gap-3 pt-7 text-[10px] text-slate-600 sm:flex-row sm:items-center">
            <span>© {new Date().getFullYear()} ANERP · Advanced Network Enterprise Resource Planning</span>
            <span>Built for connected business operations in Papua New Guinea</span>
          </div>
        </div>
      </footer>
    </main>
  );
}
