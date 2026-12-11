"use client";

import { useEffect, useState } from "react";
import Image from "next/image";
import Link from "next/link";
import {
  ArrowLeft, ArrowRight, Boxes, ClipboardList, ShoppingCart,
  Users, Wallet,
} from "lucide-react";

const slides = [
  {
    id: "finance",
    eyebrow: "Finance & reporting",
    title: "A clearer picture of business performance.",
    description: "Bring customer balances, supplier commitments and reporting into one financial view, with the detail connected to the work behind it.",
    icon: Wallet,
    tags: ["Receivables", "Payables", "Reporting"],
    imageLight: "/platform-previews/finance-light.svg",
    imageAlt: "Finance dashboard desktop screenshot showing accounts receivable and accounts payable registers",
  },
  {
    id: "sales",
    eyebrow: "Sales & receivables",
    title: "Keep sales and customer balances connected.",
    description: "Move from sales orders to customer invoices and receivables with a shared company view.",
    icon: ShoppingCart,
    tags: ["Sales orders", "Invoices", "Receivables"],
    imageLight: "/platform-previews/sales-light.svg",
    imageAlt: "Sales and receivables dashboard desktop screenshot showing customer invoices and sales orders",
  },
  {
    id: "inventory",
    eyebrow: "Inventory & warehouses",
    title: "See what is moving, and where.",
    description: "Follow stock across products, branches and warehouses. Keep balances, movements and replenishment signals close together.",
    icon: Boxes,
    tags: ["Stock balances", "Movements", "Warehouses"],
    imageLight: "/platform-previews/inventory-light.svg",
    imageAlt: "Inventory dashboard desktop screenshot showing stock by product and location and recent movements",
  },
  {
    id: "procurement",
    eyebrow: "Procurement & suppliers",
    title: "Connect every step from order to receipt.",
    description: "Keep purchase orders, incoming stock, supplier invoices and landed costs in a connected workflow.",
    icon: ClipboardList,
    tags: ["Purchase orders", "Supplier bills", "Landed costs"],
    imageLight: "/platform-previews/procurement-light.svg",
    imageAlt: "Procurement dashboard desktop screenshot showing the purchase order and supplier bill registers",
  },
  {
    id: "people",
    eyebrow: "HR & payroll",
    title: "Keep HR and payroll in sync.",
    description: "Bring employee records, payroll summaries, branch context and company controls into the same operating platform.",
    icon: Users,
    tags: ["HR", "Payroll", "Company controls"],
    imageLight: "/platform-previews/people-light.svg",
    imageAlt: "HR and payroll dashboard desktop screenshot showing the employee directory and payroll periods",
  },
];

export function CapabilityCarousel() {
  const [active, setActive] = useState(0);
  const [paused, setPaused] = useState(false);
  const slide = slides[active];
  const Icon = slide.icon;

  const previous = () => setActive((current) => (current - 1 + slides.length) % slides.length);
  const next = () => setActive((current) => (current + 1) % slides.length);

  useEffect(() => {
    if (paused) return;
    const timer = window.setInterval(() => {
      setActive((current) => (current + 1) % slides.length);
    }, 7000);
    return () => window.clearInterval(timer);
  }, [paused]);

  return (
    <section
      id="platform"
      className="marketing-section relative py-24 sm:py-28"
      onMouseEnter={() => setPaused(true)}
      onMouseLeave={() => setPaused(false)}
      onFocus={() => setPaused(true)}
      onBlur={(event) => {
        if (!event.currentTarget.contains(event.relatedTarget as Node | null)) setPaused(false);
      }}
    >
      <div className="mx-auto max-w-[1440px] px-5 sm:px-8 lg:px-12">
        <div className="mb-12 flex flex-col justify-between gap-6 lg:flex-row lg:items-end">
          <div className="max-w-[700px]">
            <p className="marketing-eyebrow">Explore the platform</p>
            <h2 className="marketing-section-title mt-5">The tools your business needs. Working together.</h2>
          </div>
          <p className="max-w-[360px] text-[12px] leading-6 text-slate-500 sm:text-[13px]">
            Move through the core areas of ANERP. Each one is connected to the same company workspace.
          </p>
        </div>

        <div className="marketing-carousel-shell overflow-hidden rounded-[26px] border border-white/[.1] bg-[#101114] shadow-[0_28px_90px_rgba(0,0,0,.35)]">
          <div key={slide.id} className="marketing-carousel-slide grid min-h-[490px] lg:grid-cols-[.88fr_1.12fr]">
            <div className="flex flex-col justify-center px-6 py-9 sm:px-10 sm:py-12 lg:px-14">
              <div className="flex items-center gap-2 text-[10px] font-semibold uppercase tracking-[.18em] text-blue-300">
                <span className="grid h-8 w-8 place-items-center rounded-xl border border-blue-400/15 bg-blue-500/[.1]"><Icon className="h-4 w-4" /></span>
                {slide.eyebrow}
              </div>
              <h3 className="mt-7 max-w-[540px] text-[30px] font-semibold leading-[1.08] tracking-[-.055em] text-white sm:text-[40px]">{slide.title}</h3>
              <p className="mt-5 max-w-[500px] text-[13px] leading-7 text-slate-400 sm:text-[14px]">{slide.description}</p>
              <div className="mt-7 flex flex-wrap gap-2">
                {slide.tags.map((tag) => <span key={tag} className="marketing-chip rounded-full border border-white/[.1] bg-white/[.035] px-3 py-1.5 text-[10px] font-medium text-slate-300">{tag}</span>)}
              </div>
              <Link href="/signin" data-anerp-event="module_explore" className="mt-9 inline-flex w-fit items-center gap-2 text-[12px] font-semibold text-white transition hover:text-blue-300">
                Explore this workspace <ArrowRight className="h-4 w-4" />
              </Link>
            </div>

            <div className="marketing-carousel-preview relative flex items-center border-t border-white/[.08] bg-[#0b0c0e] p-3 sm:p-5 lg:border-l lg:border-t-0 lg:p-6">
              <div className="relative w-full overflow-hidden rounded-[14px] border border-white/[.12] bg-[#111317] shadow-[0_24px_65px_rgba(0,0,0,.45)]">
                <div className="dashboard-shot-light">
                  <Image
                    src={slide.imageLight}
                    alt={slide.imageAlt}
                    width={1440}
                    height={900}
                    sizes="(max-width: 1024px) 100vw, 58vw"
                    className="block h-auto w-full"
                    priority={active === 0}
                  />
                </div>
              </div>
            </div>
          </div>

          <div className="flex flex-wrap items-center justify-between gap-4 border-t border-white/[.08] px-5 py-4 sm:px-8">
            <div className="flex items-center gap-2">
              <span className="mr-2 text-[10px] font-medium text-slate-500">{String(active + 1).padStart(2,"0")} / {String(slides.length).padStart(2,"0")}</span>
              {slides.map((item,index)=>(
                <button
                  key={item.id}
                  type="button"
                  aria-label={"Show " + item.eyebrow}
                  aria-pressed={index === active}
                  onClick={()=>setActive(index)}
                  className={"h-1.5 rounded-full transition-all duration-300 " + (index === active ? "w-8 bg-blue-400" : "w-3 bg-white/20 hover:bg-white/40")}
                />
              ))}
            </div>
            <div className="flex items-center gap-2">
              <button type="button" aria-label="Previous feature" onClick={previous} className="grid h-9 w-9 place-items-center rounded-full border border-white/[.13] text-slate-300 transition hover:border-white/30 hover:bg-white/[.06] hover:text-white"><ArrowLeft className="h-4 w-4" /></button>
              <button type="button" aria-label="Next feature" onClick={next} className="grid h-9 w-9 place-items-center rounded-full bg-white text-[#08090b] transition hover:bg-blue-50"><ArrowRight className="h-4 w-4" /></button>
            </div>
          </div>
        </div>
        <p className="mt-4 text-center text-[9px] text-slate-600">Dashboard previews · Select a section or use the arrows to explore</p>
      </div>
    </section>
  );
}
