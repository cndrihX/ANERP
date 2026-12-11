export function DashboardLoading() {
  return (
    <div className="min-h-[70vh]">
      <div className="mb-7 flex items-end justify-between gap-4">
        <div className="w-full max-w-lg space-y-3">
          <div className="skeleton-shimmer h-3 w-40 rounded-full" />
          <div className="skeleton-shimmer h-8 w-64 max-w-full rounded-lg" />
          <div className="skeleton-shimmer h-3 w-80 max-w-full rounded-full" />
        </div>
        <div className="skeleton-shimmer hidden h-9 w-28 rounded-xl sm:block" />
      </div>
      <div className="skeleton-shimmer mb-5 h-16 rounded-xl" />
      <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        {Array.from({ length: 4 }).map((_, index) => <div key={index} className="rounded-2xl border border-slate-200 bg-white p-5">
          <div className="skeleton-shimmer h-3 w-28 rounded-full" />
          <div className="skeleton-shimmer mt-5 h-8 w-36 rounded-lg" />
          <div className="skeleton-shimmer mt-3 h-3 w-24 rounded-full" />
        </div>)}
      </div>
      <div className="mt-5 grid gap-5 xl:grid-cols-[1.3fr_.7fr]">
        <div className="rounded-2xl border border-slate-200 bg-white p-6"><div className="skeleton-shimmer h-4 w-40 rounded-full" /><div className="skeleton-shimmer mt-6 h-52 rounded-xl" /></div>
        <div className="rounded-2xl border border-slate-200 bg-white p-6"><div className="skeleton-shimmer h-4 w-36 rounded-full" />{Array.from({length:4}).map((_,i)=><div key={i} className="skeleton-shimmer mt-6 h-8 rounded-lg" />)}</div>
      </div>
    </div>
  );
}
