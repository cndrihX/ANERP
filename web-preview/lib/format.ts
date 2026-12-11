export function formatCurrency(value: number | string | null | undefined, currency = "PGK") {
  const amount = Number(value ?? 0);
  if (!Number.isFinite(amount)) return "—";
  return new Intl.NumberFormat("en-PG", {
    style: "currency",
    currency,
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(amount);
}

export function formatQuantity(value: number | string | null | undefined) {
  const amount = Number(value ?? 0);
  if (!Number.isFinite(amount)) return "—";
  return new Intl.NumberFormat("en-PG", {
    minimumFractionDigits: 0,
    maximumFractionDigits: 3,
  }).format(amount);
}

export function formatNumber(value: number | string | null | undefined) {
  const amount = Number(value ?? 0);
  if (!Number.isFinite(amount)) return "—";
  return new Intl.NumberFormat("en-PG", {
    maximumFractionDigits: 0,
  }).format(amount);
}

/**
 * PostgreSQL NUMERIC columns are returned by node-postgres as strings to
 * preserve decimal precision. Format them at the UI boundary instead of
 * displaying the raw database representation.
 */
export function formatDemoCell(key: string, value: string | number | null | undefined) {
  if (value === null || value === undefined || value === "") return "—";
  const raw = String(value).trim();
  if (!/^[+-]?(?:\d+\.?\d*|\.\d+)$/.test(raw)) return raw;

  const amount = Number(raw);
  if (!Number.isFinite(amount)) return raw;

  const normalizedKey = key.toLowerCase();
  if (/(amount|total|paid|settled|balance|unit_cost|stock_value|revenue|gross|net|volume|^ar$|^ap$|^value$)/.test(normalizedKey)) {
    return formatCurrency(amount);
  }
  if (/(quantity|on_hand|reorder_at|reorder_level)/.test(normalizedKey)) {
    return formatQuantity(amount);
  }
  return formatNumber(amount);
}
