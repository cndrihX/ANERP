import { query } from "@/lib/db";
import { canViewSensitiveDemoData, type DemoModuleKey } from "@/lib/access-control";
import { formatCurrency } from "@/lib/format";

export type PublicOverview = {
  companyName: string;
  currency: string;
  branches: number;
  activeEmployees: number;
  activeProducts: number;
  monthRevenue: number;
  openReceivables: number;
  openPayables: number;
  inventoryValue: number;
  openPurchaseOrders: number;
  customerCount: number;
  supplierCount: number;
  warehouseCount: number;
  salesOrderCount: number;
  invoiceCount: number;
  revenueTrend: RevenuePoint[];
  branchesPreview: { name: string; province: string | null; people: number; stockValue: number }[];
  recentActivity: { id: string; title: string; detail: string | null; occurredAt: string; branch: string | null }[];
  recentInvoices: { number: string; customer: string; date: string; total: number; balance: number }[];
};

export type RevenuePoint = { month: string; amount: number };
export type ModuleColumn = { key: string; label: string; align?: string; emphasis?: boolean };
export type ModuleRow = Record<string, string | number | null>;
export type DemoModuleTable = { title: string; description: string; columns: ModuleColumn[]; rows: ModuleRow[] };
export type DemoModuleData = {
  title: string;
  description: string;
  stats: { label: string; value: string; hint?: string }[];
  tables: DemoModuleTable[];
};

function number(value: string | number | null | undefined) {
  return Number(value ?? 0);
}

function dateText(value: string | Date | null | undefined) {
  return value ? String(value).slice(0, 10) : "—";
}

function money(value: string | number | null | undefined) {
  return formatCurrency(number(value));
}

export async function getPublicOverview(): Promise<PublicOverview> {
  const slug = process.env.DEMO_COMPANY_SLUG || "kumul-trade-demo";
  const result = await query<{
    id: string;
    company_name: string;
    currency: string;
    branches: string;
    active_employees: string;
    active_products: string;
    month_revenue: string;
    open_receivables: string;
    open_payables: string;
    inventory_value: string;
    open_purchase_orders: string;
    customer_count: string;
    supplier_count: string;
    warehouse_count: string;
    sales_order_count: string;
    invoice_count: string;
  }>(
    `SELECT c.id::text, c.name AS company_name, c.currency,
       (SELECT COUNT(*) FROM branches b WHERE b.company_id=c.id AND b.is_active) AS branches,
       (SELECT COUNT(*) FROM employees e WHERE e.company_id=c.id AND e.status='active') AS active_employees,
       (SELECT COUNT(*) FROM products p WHERE p.company_id=c.id AND p.is_active) AS active_products,
       (SELECT COALESCE(SUM(i.total_amount),0) FROM customer_invoices i WHERE i.company_id=c.id AND i.status='posted' AND i.invoice_date >= date_trunc('month', CURRENT_DATE)::date) AS month_revenue,
       (SELECT COALESCE(SUM(i.total_amount-i.paid_amount),0) FROM customer_invoices i WHERE i.company_id=c.id AND i.status='posted') AS open_receivables,
       (SELECT COALESCE(SUM(b.total_amount-b.paid_amount),0) FROM supplier_bills b WHERE b.company_id=c.id AND b.status='posted') AS open_payables,
       (SELECT COALESCE(SUM(ib.quantity_on_hand*ib.average_unit_cost),0) FROM inventory_balances ib WHERE ib.company_id=c.id) AS inventory_value,
       (SELECT COUNT(*) FROM purchase_orders po WHERE po.company_id=c.id AND po.status IN ('draft','submitted','approved')) AS open_purchase_orders,
       (SELECT COUNT(*) FROM customers cu WHERE cu.company_id=c.id AND cu.status='active') AS customer_count,
       (SELECT COUNT(*) FROM suppliers su WHERE su.company_id=c.id AND su.status='active') AS supplier_count,
       (SELECT COUNT(*) FROM warehouses wh WHERE wh.company_id=c.id AND wh.is_active) AS warehouse_count,
       (SELECT COUNT(*) FROM sales_orders so WHERE so.company_id=c.id) AS sales_order_count,
       (SELECT COUNT(*) FROM customer_invoices ci WHERE ci.company_id=c.id AND ci.status='posted') AS invoice_count
      FROM companies c WHERE c.slug=$1 AND c.is_active=TRUE AND c.is_demo=TRUE LIMIT 1`,
    [slug],
  );
  const row = result.rows[0];
  if (!row) throw new Error("The ANERP demo company was not found in the database.");

  const [trend, branches, events, invoices] = await Promise.all([
    query<{ month: string; amount: string }>(
      `SELECT TO_CHAR(m.month_start,'Mon') AS month, COALESCE(SUM(i.total_amount),0)::text AS amount
         FROM generate_series(date_trunc('month',CURRENT_DATE)-interval '5 months',date_trunc('month',CURRENT_DATE),interval '1 month') AS m(month_start)
         LEFT JOIN customer_invoices i ON i.company_id=$1 AND i.status='posted' AND date_trunc('month',i.invoice_date)=m.month_start
        GROUP BY m.month_start ORDER BY m.month_start`,
      [row.id],
    ),
    query<{ name: string; province: string | null; people: string; stock_value: string }>(
      `SELECT b.name,b.province,
              (SELECT COUNT(*) FROM employees e WHERE e.company_id=b.company_id AND e.branch_id=b.id AND e.status='active') AS people,
              (SELECT COALESCE(SUM(ib.quantity_on_hand*ib.average_unit_cost),0) FROM inventory_balances ib WHERE ib.company_id=b.company_id AND ib.branch_id=b.id) AS stock_value
         FROM branches b WHERE b.company_id=$1 AND b.is_active ORDER BY b.name`,
      [row.id],
    ),
    query<{ id: string; title: string; detail: string | null; occurred_at: Date; branch: string | null }>(
      `SELECT a.id::text,a.title,a.detail,a.occurred_at,b.name AS branch
         FROM activity_events a LEFT JOIN branches b ON b.id=a.branch_id
        WHERE a.company_id=$1 ORDER BY a.occurred_at DESC LIMIT 5`,
      [row.id],
    ),
    query<{ number: string; customer: string; date: Date; total: string; balance: string }>(
      `SELECT i.invoice_number AS number,c.name AS customer,i.invoice_date AS date,
              i.total_amount::text AS total,(i.total_amount-i.paid_amount)::text AS balance
         FROM customer_invoices i JOIN customers c ON c.id=i.customer_id
        WHERE i.company_id=$1 AND i.status='posted' ORDER BY i.invoice_date DESC LIMIT 5`,
      [row.id],
    ),
  ]);

  return {
    companyName: row.company_name,
    currency: row.currency,
    branches: number(row.branches),
    activeEmployees: number(row.active_employees),
    activeProducts: number(row.active_products),
    monthRevenue: number(row.month_revenue),
    openReceivables: number(row.open_receivables),
    openPayables: number(row.open_payables),
    inventoryValue: number(row.inventory_value),
    openPurchaseOrders: number(row.open_purchase_orders),
    customerCount: number(row.customer_count),
    supplierCount: number(row.supplier_count),
    warehouseCount: number(row.warehouse_count),
    salesOrderCount: number(row.sales_order_count),
    invoiceCount: number(row.invoice_count),
    revenueTrend: trend.rows.map((point) => ({ month: point.month, amount: number(point.amount) })),
    branchesPreview: branches.rows.map((branch) => ({
      name: branch.name, province: branch.province, people: number(branch.people), stockValue: number(branch.stock_value),
    })),
    recentActivity: events.rows.map((event) => ({
      id: event.id, title: event.title, detail: event.detail,
      occurredAt: event.occurred_at.toISOString(), branch: event.branch,
    })),
    recentInvoices: invoices.rows.map((invoice) => ({
      number: invoice.number, customer: invoice.customer, date: dateText(invoice.date),
      total: number(invoice.total), balance: number(invoice.balance),
    })),
  };
}

export async function getDashboardData(companyId: string, roleCode: string) {
  const canViewSensitive = canViewSensitiveDemoData(roleCode);
  const company = await query<{ id: string; name: string; currency: string }>(
    "SELECT id::text, name, currency FROM companies WHERE id=$1 AND is_active=TRUE AND is_demo=TRUE",
    [companyId],
  );
  if (!company.rows[0]) throw new Error("This account is not assigned to the ANERP demo workspace.");

  const metricsSql = canViewSensitive
    ? `SELECT
        (SELECT COUNT(*) FROM branches WHERE company_id=$1 AND is_active) AS branches,
        (SELECT COUNT(*) FROM employees WHERE company_id=$1 AND status='active') AS active_employees,
        (SELECT COUNT(*) FROM products WHERE company_id=$1 AND is_active) AS active_products,
        (SELECT COALESCE(SUM(total_amount),0) FROM customer_invoices WHERE company_id=$1 AND status='posted' AND invoice_date >= date_trunc('month',CURRENT_DATE)::date) AS month_revenue,
        (SELECT COALESCE(SUM(total_amount-paid_amount),0) FROM customer_invoices WHERE company_id=$1 AND status='posted') AS open_receivables,
        (SELECT COALESCE(SUM(total_amount-paid_amount),0) FROM supplier_bills WHERE company_id=$1 AND status='posted') AS open_payables,
        (SELECT COALESCE(SUM(quantity_on_hand*average_unit_cost),0) FROM inventory_balances WHERE company_id=$1) AS inventory_value,
        (SELECT COUNT(*) FROM purchase_orders WHERE company_id=$1 AND status IN ('draft','submitted','approved')) AS open_purchase_orders`
    : `SELECT
        (SELECT COUNT(*) FROM branches WHERE company_id=$1 AND is_active) AS branches,
        (SELECT COUNT(*) FROM employees WHERE company_id=$1 AND status='active') AS active_employees,
        (SELECT COUNT(*) FROM products WHERE company_id=$1 AND is_active) AS active_products,
        (SELECT COUNT(*) FROM purchase_orders WHERE company_id=$1 AND status IN ('draft','submitted','approved')) AS open_purchase_orders`;

  const [overviewRows, lowStockRows] = await Promise.all([
    query<{
      branches: string; active_employees: string; active_products: string;
      month_revenue?: string; open_receivables?: string; open_payables?: string;
      inventory_value?: string; open_purchase_orders: string;
    }>(metricsSql, [companyId]),
    query<{ count: string }>(
      `SELECT COUNT(*) AS count FROM (
         SELECT p.id FROM products p LEFT JOIN inventory_balances ib ON ib.product_id=p.id AND ib.company_id=p.company_id
          WHERE p.company_id=$1 AND p.is_active GROUP BY p.id,p.reorder_level
         HAVING COALESCE(SUM(ib.quantity_on_hand),0) <= p.reorder_level
       ) low_stock`,
      [companyId],
    ),
  ]);

  const rawMetrics = overviewRows.rows[0];
  const metrics: {
    branches: number; activeEmployees: number; activeProducts: number;
    openPurchaseOrders: number; lowStockItems: number;
    monthRevenue?: number; openReceivables?: number; openPayables?: number; inventoryValue?: number;
  } = {
    branches: number(rawMetrics.branches),
    activeEmployees: number(rawMetrics.active_employees),
    activeProducts: number(rawMetrics.active_products),
    openPurchaseOrders: number(rawMetrics.open_purchase_orders),
    lowStockItems: number(lowStockRows.rows[0]?.count),
  };

  let revenue: RevenuePoint[] = [];
  let activity: { id: string; eventType: string; title: string; detail: string | null; amount?: number | null; occurredAt: string; branchName: string | null }[] = [];
  let invoices: { number: string; date: string; dueDate: string; customer: string; balance?: number }[] = [];

  if (canViewSensitive) {
    const [revenueRows, activityRows, invoiceRows] = await Promise.all([
      query<{ month: string; amount: string }>(
        `SELECT TO_CHAR(months.month_start,'Mon') AS month,COALESCE(SUM(i.total_amount),0)::text AS amount
           FROM generate_series(date_trunc('month',CURRENT_DATE)-interval '5 months',date_trunc('month',CURRENT_DATE),interval '1 month') AS months(month_start)
           LEFT JOIN customer_invoices i ON i.company_id=$1 AND i.status='posted' AND date_trunc('month',i.invoice_date)=months.month_start
          GROUP BY months.month_start ORDER BY months.month_start`,
        [companyId],
      ),
      query<{ id: string; event_type: string; title: string; detail: string | null; amount: string | null; occurred_at: Date; branch_name: string | null }>(
        `SELECT a.id::text,a.event_type,a.title,a.detail,a.amount::text,a.occurred_at,b.name AS branch_name
           FROM activity_events a LEFT JOIN branches b ON b.id=a.branch_id
          WHERE a.company_id=$1 ORDER BY a.occurred_at DESC LIMIT 7`,
        [companyId],
      ),
      query<{ invoice_number: string; invoice_date: Date; due_date: Date; customer_name: string; total_amount: string; paid_amount: string }>(
        `SELECT i.invoice_number,i.invoice_date,i.due_date,c.name AS customer_name,i.total_amount::text,i.paid_amount::text
           FROM customer_invoices i JOIN customers c ON c.id=i.customer_id
          WHERE i.company_id=$1 AND i.status='posted' ORDER BY i.invoice_date DESC LIMIT 6`,
        [companyId],
      ),
    ]);
    metrics.monthRevenue = number(rawMetrics.month_revenue);
    metrics.openReceivables = number(rawMetrics.open_receivables);
    metrics.openPayables = number(rawMetrics.open_payables);
    metrics.inventoryValue = number(rawMetrics.inventory_value);
    revenue = revenueRows.rows.map((row) => ({ month: row.month, amount: number(row.amount) }));
    activity = activityRows.rows.map((row) => ({
      id: row.id, eventType: row.event_type, title: row.title, detail: row.detail,
      amount: row.amount === null ? null : number(row.amount),
      occurredAt: row.occurred_at.toISOString(), branchName: row.branch_name,
    }));
    invoices = invoiceRows.rows.map((row) => ({
      number: row.invoice_number, date: dateText(row.invoice_date), dueDate: dateText(row.due_date),
      customer: row.customer_name, balance: number(row.total_amount) - number(row.paid_amount),
    }));
  } else {
    const [activityRows, invoiceRows] = await Promise.all([
      query<{ id: string; event_type: string; title: string; occurred_at: Date; branch_name: string | null }>(
        `SELECT a.id::text,a.event_type,a.title,a.occurred_at,b.name AS branch_name
           FROM activity_events a LEFT JOIN branches b ON b.id=a.branch_id
          WHERE a.company_id=$1 ORDER BY a.occurred_at DESC LIMIT 7`,
        [companyId],
      ),
      query<{ invoice_number: string; invoice_date: Date; due_date: Date; customer_name: string }>(
        `SELECT i.invoice_number,i.invoice_date,i.due_date,c.name AS customer_name
           FROM customer_invoices i JOIN customers c ON c.id=i.customer_id
          WHERE i.company_id=$1 AND i.status='posted' ORDER BY i.invoice_date DESC LIMIT 6`,
        [companyId],
      ),
    ]);
    activity = activityRows.rows.map((row) => ({
      id: row.id, eventType: row.event_type, title: row.title, detail: null,
      occurredAt: row.occurred_at.toISOString(), branchName: row.branch_name,
    }));
    invoices = invoiceRows.rows.map((row) => ({
      number: row.invoice_number, date: dateText(row.invoice_date), dueDate: dateText(row.due_date),
      customer: row.customer_name,
    }));
  }

  return {
    company: company.rows[0],
    metrics,
    revenue,
    activity,
    invoices,
    refreshedAt: new Date().toISOString(),
  };
}

export async function getDemoModuleData(companyId: string, section: DemoModuleKey, roleCode: string): Promise<DemoModuleData> {
  const canViewSensitive = canViewSensitiveDemoData(roleCode);
  const company = await query<{ id: string; name: string }>(
    "SELECT id::text,name FROM companies WHERE id=$1 AND is_demo=TRUE AND is_active=TRUE",
    [companyId],
  );
  if (!company.rows[0]) throw new Error("Demo tenant not found.");
  const companyName = company.rows[0].name;

  switch (section) {
    case "sales": {
      const [invoices, orders, metrics] = await Promise.all([
        canViewSensitive
          ? query<any>(`SELECT i.invoice_number AS ref,c.name AS customer,i.invoice_date::text AS date,i.due_date::text AS due,
                              i.total_amount::text AS total,i.paid_amount::text AS paid,(i.total_amount-i.paid_amount)::text AS balance,i.status
                         FROM customer_invoices i JOIN customers c ON c.id=i.customer_id
                        WHERE i.company_id=$1 ORDER BY i.invoice_date DESC LIMIT 25`, [companyId])
          : query<any>(`SELECT i.invoice_number AS ref,c.name AS customer,i.invoice_date::text AS date,i.due_date::text AS due,i.status
                         FROM customer_invoices i JOIN customers c ON c.id=i.customer_id
                        WHERE i.company_id=$1 ORDER BY i.invoice_date DESC LIMIT 25`, [companyId]),
        canViewSensitive
          ? query<any>(`SELECT so.order_number AS ref,c.name AS customer,so.order_date::text AS date,so.status,so.total_amount::text AS total
                         FROM sales_orders so JOIN customers c ON c.id=so.customer_id
                        WHERE so.company_id=$1 ORDER BY so.order_date DESC LIMIT 25`, [companyId])
          : query<any>(`SELECT so.order_number AS ref,c.name AS customer,so.order_date::text AS date,so.status
                         FROM sales_orders so JOIN customers c ON c.id=so.customer_id
                        WHERE so.company_id=$1 ORDER BY so.order_date DESC LIMIT 25`, [companyId]),
        canViewSensitive
          ? query<any>(`SELECT COUNT(*)::text AS docs,COALESCE(SUM(total_amount-paid_amount),0)::text AS balance,
                              COALESCE(SUM(total_amount),0)::text AS volume
                         FROM customer_invoices WHERE company_id=$1 AND status='posted'`, [companyId])
          : query<any>(`SELECT COUNT(*)::text AS docs FROM customer_invoices WHERE company_id=$1 AND status='posted'`, [companyId]),
      ]);
      return {
        title: "Sales & receivables",
        description: canViewSensitive
          ? "Customer invoices, sales orders and balances for the synthetic " + companyName + " tenant."
          : "Browse synthetic invoices and sales orders. Invoice totals, settlements, receivables and other monetary values are hidden for this role.",
        stats: canViewSensitive ? [
          { label: "Posted invoices", value: String(metrics.rows[0].docs), hint: "Synthetic demo ledger" },
          { label: "Sales orders", value: String(orders.rows.length), hint: "Synthetic order register" },
          { label: "Invoice volume", value: money(metrics.rows[0].volume), hint: "Posted invoice totals" },
          { label: "Open customer balance", value: money(metrics.rows[0].balance), hint: "Outstanding demo receivables" },
        ] : [
          { label: "Posted invoices", value: String(metrics.rows[0].docs), hint: "Synthetic demo ledger" },
          { label: "Sales orders", value: String(orders.rows.length), hint: "Synthetic order register" },
          { label: "Invoice records shown", value: String(invoices.rows.length), hint: "Latest synthetic documents" },
        ],
        tables: [
          { title: "Customer invoices", description: "Synthetic invoice register · latest first", columns: canViewSensitive ? [
            {key:"ref",label:"Invoice",emphasis:true},{key:"customer",label:"Customer"},{key:"date",label:"Invoice date"},
            {key:"due",label:"Due date"},{key:"total",label:"Total",align:"right"},{key:"paid",label:"Paid",align:"right"},
            {key:"balance",label:"Balance",align:"right"},{key:"status",label:"Status"}
          ] : [
            {key:"ref",label:"Invoice",emphasis:true},{key:"customer",label:"Customer"},{key:"date",label:"Invoice date"},
            {key:"due",label:"Due date"},{key:"status",label:"Status"}
          ], rows: invoices.rows },
          { title: "Sales orders", description: "Demo order register", columns: canViewSensitive ? [
            {key:"ref",label:"Order",emphasis:true},{key:"customer",label:"Customer"},{key:"date",label:"Order date"},
            {key:"total",label:"Order value",align:"right"},{key:"status",label:"Status"}
          ] : [
            {key:"ref",label:"Order",emphasis:true},{key:"customer",label:"Customer"},{key:"date",label:"Order date"},
            {key:"status",label:"Status"}
          ], rows: orders.rows },
        ],
      };
    }
    case "inventory": {
      const [products, movement, metrics] = await Promise.all([
        canViewSensitive
          ? query<any>(`SELECT p.sku,p.name AS product,p.category,w.name AS warehouse,b.name AS branch,
                               COALESCE(SUM(ib.quantity_on_hand),0)::text AS on_hand,p.reorder_level::text AS reorder_at,
                               COALESCE(AVG(ib.average_unit_cost),p.standard_cost)::text AS unit_cost,
                               COALESCE(SUM(ib.quantity_on_hand*ib.average_unit_cost),0)::text AS stock_value
                          FROM products p LEFT JOIN inventory_balances ib ON ib.product_id=p.id AND ib.company_id=p.company_id
                          LEFT JOIN warehouses w ON w.id=ib.warehouse_id LEFT JOIN branches b ON b.id=ib.branch_id
                         WHERE p.company_id=$1 AND p.is_active
                         GROUP BY p.id,p.sku,p.name,p.category,w.name,b.name,p.reorder_level,p.standard_cost
                         ORDER BY p.name LIMIT 50`, [companyId])
          : query<any>(`SELECT p.sku,p.name AS product,p.category,w.name AS warehouse,b.name AS branch,
                               COALESCE(SUM(ib.quantity_on_hand),0)::text AS on_hand,p.reorder_level::text AS reorder_at
                          FROM products p LEFT JOIN inventory_balances ib ON ib.product_id=p.id AND ib.company_id=p.company_id
                          LEFT JOIN warehouses w ON w.id=ib.warehouse_id LEFT JOIN branches b ON b.id=ib.branch_id
                         WHERE p.company_id=$1 AND p.is_active
                         GROUP BY p.id,p.sku,p.name,p.category,w.name,b.name,p.reorder_level
                         ORDER BY p.name LIMIT 50`, [companyId]),
        canViewSensitive
          ? query<any>(`SELECT sm.reference AS ref,p.name AS product,sm.movement_type AS movement,sm.quantity::text AS quantity,
                               sm.unit_cost::text AS unit_cost,sm.occurred_at::date::text AS date
                          FROM stock_movements sm JOIN products p ON p.id=sm.product_id
                         WHERE sm.company_id=$1 ORDER BY sm.occurred_at DESC LIMIT 12`, [companyId])
          : query<any>(`SELECT sm.reference AS ref,p.name AS product,sm.movement_type AS movement,sm.quantity::text AS quantity,
                               sm.occurred_at::date::text AS date
                          FROM stock_movements sm JOIN products p ON p.id=sm.product_id
                         WHERE sm.company_id=$1 ORDER BY sm.occurred_at DESC LIMIT 12`, [companyId]),
        canViewSensitive
          ? query<any>(`SELECT COUNT(DISTINCT p.id)::text AS products,
                               COALESCE(SUM(ib.quantity_on_hand*ib.average_unit_cost),0)::text AS value,
                               COUNT(DISTINCT p.id) FILTER (WHERE COALESCE(ib.quantity_on_hand,0) <= p.reorder_level)::text AS low
                          FROM products p LEFT JOIN inventory_balances ib ON ib.product_id=p.id AND ib.company_id=p.company_id
                         WHERE p.company_id=$1 AND p.is_active`, [companyId])
          : query<any>(`SELECT COUNT(DISTINCT p.id)::text AS products,
                               COUNT(DISTINCT p.id) FILTER (WHERE COALESCE(stock.quantity,0) <= p.reorder_level)::text AS low
                          FROM products p
                          LEFT JOIN (SELECT product_id,SUM(quantity_on_hand) AS quantity FROM inventory_balances WHERE company_id=$1 GROUP BY product_id) stock ON stock.product_id=p.id
                         WHERE p.company_id=$1 AND p.is_active`, [companyId]),
      ]);
      return {
        title:"Inventory",
        description: canViewSensitive
          ? "Browse the demo stock catalogue, branch balances and synthetic stock movements."
          : "Browse the demo stock catalogue, branch balances and movements. Unit costs and stock valuation are hidden for this role.",
        stats: canViewSensitive ? [
          {label:"Active products",value:metrics.rows[0].products,hint:"Synthetic product catalogue"},
          {label:"Inventory value",value:money(metrics.rows[0].value),hint:"On-hand quantity × average cost"},
          {label:"Low stock lines",value:metrics.rows[0].low,hint:"At or below demo reorder level"},
          {label:"Movement sample",value:String(movement.rows.length),hint:"Recent stock movements"},
        ] : [
          {label:"Active products",value:metrics.rows[0].products,hint:"Synthetic product catalogue"},
          {label:"Low stock lines",value:metrics.rows[0].low,hint:"At or below demo reorder level"},
          {label:"Movement sample",value:String(movement.rows.length),hint:"Recent stock movements"},
        ],
        tables:[
          {title:"Stock by product and location",description:"On-hand balances in the isolated demo dataset",columns:canViewSensitive ? [
            {key:"sku",label:"SKU",emphasis:true},{key:"product",label:"Product"},{key:"category",label:"Category"},
            {key:"warehouse",label:"Warehouse"},{key:"branch",label:"Branch"},{key:"on_hand",label:"On hand",align:"right"},
            {key:"reorder_at",label:"Reorder at",align:"right"},{key:"unit_cost",label:"Unit cost",align:"right"},
            {key:"stock_value",label:"Stock value",align:"right"}
          ] : [
            {key:"sku",label:"SKU",emphasis:true},{key:"product",label:"Product"},{key:"category",label:"Category"},
            {key:"warehouse",label:"Warehouse"},{key:"branch",label:"Branch"},{key:"on_hand",label:"On hand",align:"right"},
            {key:"reorder_at",label:"Reorder at",align:"right"}
          ],rows:products.rows},
          {title:"Recent stock movements",description:"Read-only movement history",columns:canViewSensitive ? [
            {key:"ref",label:"Reference",emphasis:true},{key:"product",label:"Product"},{key:"movement",label:"Movement"},
            {key:"quantity",label:"Quantity",align:"right"},{key:"unit_cost",label:"Unit cost",align:"right"},{key:"date",label:"Date"}
          ] : [
            {key:"ref",label:"Reference",emphasis:true},{key:"product",label:"Product"},{key:"movement",label:"Movement"},
            {key:"quantity",label:"Quantity",align:"right"},{key:"date",label:"Date"}
          ],rows:movement.rows},
        ],
      };
    }
    case "procurement": {
      const [orders,bills,metrics] = await Promise.all([
        canViewSensitive
          ? query<any>(`SELECT po.order_number AS ref,s.name AS supplier,po.order_date::text AS date,po.status,po.total_amount::text AS total
                         FROM purchase_orders po JOIN suppliers s ON s.id=po.supplier_id
                        WHERE po.company_id=$1 ORDER BY po.order_date DESC`,[companyId])
          : query<any>(`SELECT po.order_number AS ref,s.name AS supplier,po.order_date::text AS date,po.status
                         FROM purchase_orders po JOIN suppliers s ON s.id=po.supplier_id
                        WHERE po.company_id=$1 ORDER BY po.order_date DESC`,[companyId]),
        canViewSensitive
          ? query<any>(`SELECT sb.bill_number AS ref,s.name AS supplier,sb.bill_date::text AS date,sb.due_date::text AS due,
                               sb.status,sb.total_amount::text AS total,sb.paid_amount::text AS paid
                          FROM supplier_bills sb JOIN suppliers s ON s.id=sb.supplier_id
                         WHERE sb.company_id=$1 ORDER BY sb.bill_date DESC`,[companyId])
          : query<any>(`SELECT sb.bill_number AS ref,s.name AS supplier,sb.bill_date::text AS date,sb.due_date::text AS due,sb.status
                          FROM supplier_bills sb JOIN suppliers s ON s.id=sb.supplier_id
                         WHERE sb.company_id=$1 ORDER BY sb.bill_date DESC`,[companyId]),
        canViewSensitive
          ? query<any>(`SELECT COUNT(*) FILTER (WHERE status IN ('draft','submitted','approved'))::text AS open_orders,
                               COALESCE(SUM(total_amount-paid_amount),0)::text AS due
                          FROM supplier_bills WHERE company_id=$1`,[companyId])
          : query<any>(`SELECT COUNT(*) FILTER (WHERE status IN ('draft','submitted','approved'))::text AS open_orders
                          FROM purchase_orders WHERE company_id=$1`,[companyId]),
      ]);
      return {
        title:"Procurement",
        description: canViewSensitive
          ? "Supplier purchase orders, incoming commitments and synthetic supplier bills."
          : "Browse supplier purchase orders and bill status. Procurement monetary values and supplier payment details are hidden for this role.",
        stats: canViewSensitive ? [
          {label:"Open purchase orders",value:metrics.rows[0].open_orders,hint:"Draft, submitted or approved"},
          {label:"Supplier bill balance",value:money(metrics.rows[0].due),hint:"Outstanding demo payables"},
          {label:"Purchase orders",value:String(orders.rows.length),hint:"Sampled order register"},
          {label:"Supplier bills",value:String(bills.rows.length),hint:"Sampled bill register"},
        ] : [
          {label:"Open purchase orders",value:metrics.rows[0].open_orders,hint:"Draft, submitted or approved"},
          {label:"Purchase orders",value:String(orders.rows.length),hint:"Sampled order register"},
          {label:"Supplier bills",value:String(bills.rows.length),hint:"Sampled bill register"},
        ],
        tables:[
          {title:"Purchase orders",description:"Synthetic procurement commitments",columns:canViewSensitive ? [
            {key:"ref",label:"PO number",emphasis:true},{key:"supplier",label:"Supplier"},{key:"date",label:"Order date"},
            {key:"total",label:"Total",align:"right"},{key:"status",label:"Status"}
          ] : [
            {key:"ref",label:"PO number",emphasis:true},{key:"supplier",label:"Supplier"},{key:"date",label:"Order date"},{key:"status",label:"Status"}
          ],rows:orders.rows},
          {title:"Supplier bills",description:"Synthetic supplier invoice register",columns:canViewSensitive ? [
            {key:"ref",label:"Bill",emphasis:true},{key:"supplier",label:"Supplier"},{key:"date",label:"Bill date"},
            {key:"due",label:"Due date"},{key:"total",label:"Total",align:"right"},{key:"paid",label:"Paid",align:"right"},{key:"status",label:"Status"}
          ] : [
            {key:"ref",label:"Bill",emphasis:true},{key:"supplier",label:"Supplier"},{key:"date",label:"Bill date"},
            {key:"due",label:"Due date"},{key:"status",label:"Status"}
          ],rows:bills.rows},
        ],
      };
    }
    case "finance": {
      const [ar,ap,metrics] = await Promise.all([
        canViewSensitive
          ? query<any>(`SELECT i.invoice_number AS ref,c.name AS counterparty,i.invoice_date::text AS date,
                               i.total_amount::text AS total,i.paid_amount::text AS settled,(i.total_amount-i.paid_amount)::text AS balance,i.status
                          FROM customer_invoices i JOIN customers c ON c.id=i.customer_id
                         WHERE i.company_id=$1 AND i.status='posted' ORDER BY i.invoice_date DESC LIMIT 30`,[companyId])
          : query<any>(`SELECT i.invoice_number AS ref,c.name AS counterparty,i.invoice_date::text AS date,i.status
                          FROM customer_invoices i JOIN customers c ON c.id=i.customer_id
                         WHERE i.company_id=$1 AND i.status='posted' ORDER BY i.invoice_date DESC LIMIT 30`,[companyId]),
        canViewSensitive
          ? query<any>(`SELECT sb.bill_number AS ref,s.name AS counterparty,sb.bill_date::text AS date,
                               sb.total_amount::text AS total,sb.paid_amount::text AS settled,(sb.total_amount-sb.paid_amount)::text AS balance,sb.status
                          FROM supplier_bills sb JOIN suppliers s ON s.id=sb.supplier_id
                         WHERE sb.company_id=$1 AND sb.status='posted' ORDER BY sb.bill_date DESC LIMIT 30`,[companyId])
          : query<any>(`SELECT sb.bill_number AS ref,s.name AS counterparty,sb.bill_date::text AS date,sb.status
                          FROM supplier_bills sb JOIN suppliers s ON s.id=sb.supplier_id
                         WHERE sb.company_id=$1 AND sb.status='posted' ORDER BY sb.bill_date DESC LIMIT 30`,[companyId]),
        canViewSensitive
          ? query<any>(`SELECT (SELECT COALESCE(SUM(total_amount-paid_amount),0) FROM customer_invoices WHERE company_id=$1 AND status='posted')::text AS ar,
                               (SELECT COALESCE(SUM(total_amount-paid_amount),0) FROM supplier_bills WHERE company_id=$1 AND status='posted')::text AS ap,
                               (SELECT COUNT(*) FROM payroll_runs WHERE company_id=$1)::text AS payroll_runs`,[companyId])
          : query<any>(`SELECT (SELECT COUNT(*) FROM customer_invoices WHERE company_id=$1 AND status='posted')::text AS ar_docs,
                               (SELECT COUNT(*) FROM supplier_bills WHERE company_id=$1 AND status='posted')::text AS ap_docs`,[companyId]),
      ]);
      return {
        title:"Finance",
        description: canViewSensitive
          ? "Demo accounts receivable and payable ledgers with balances derived from synthetic posted documents."
          : "Browse finance document references and status. Invoice totals, settlements, receivable and payable balances are hidden for this role.",
        stats:canViewSensitive ? [
          {label:"Open receivables",value:money(metrics.rows[0].ar),hint:"Customer invoice balances"},
          {label:"Open payables",value:money(metrics.rows[0].ap),hint:"Supplier bill balances"},
          {label:"AR documents",value:String(ar.rows.length),hint:"Posted customer invoices"},
          {label:"AP documents",value:String(ap.rows.length),hint:"Posted supplier bills"},
        ] : [
          {label:"Customer invoice records",value:metrics.rows[0].ar_docs,hint:"Posted demo documents"},
          {label:"Supplier bill records",value:metrics.rows[0].ap_docs,hint:"Posted demo documents"},
        ],
        tables:[
          {title:"Accounts receivable",description:"Synthetic customer invoice register",columns:canViewSensitive ? [
            {key:"ref",label:"Invoice",emphasis:true},{key:"counterparty",label:"Customer"},{key:"date",label:"Date"},
            {key:"total",label:"Invoice total",align:"right"},{key:"settled",label:"Settled",align:"right"},{key:"balance",label:"Balance",align:"right"}
          ] : [
            {key:"ref",label:"Invoice",emphasis:true},{key:"counterparty",label:"Customer"},{key:"date",label:"Date"},{key:"status",label:"Status"}
          ],rows:ar.rows},
          {title:"Accounts payable",description:"Synthetic supplier bill register",columns:canViewSensitive ? [
            {key:"ref",label:"Bill",emphasis:true},{key:"counterparty",label:"Supplier"},{key:"date",label:"Date"},
            {key:"total",label:"Bill total",align:"right"},{key:"settled",label:"Settled",align:"right"},{key:"balance",label:"Balance",align:"right"}
          ] : [
            {key:"ref",label:"Bill",emphasis:true},{key:"counterparty",label:"Supplier"},{key:"date",label:"Date"},{key:"status",label:"Status"}
          ],rows:ap.rows},
        ],
      };
    }
    case "people": {
      const [employees,payroll] = await Promise.all([
        canViewSensitive
          ? query<any>(`SELECT e.employee_number AS ref,concat(e.first_name,' ',e.last_name) AS employee,
                               e.department,e.position,b.name AS branch,e.status
                          FROM employees e LEFT JOIN branches b ON b.id=e.branch_id
                         WHERE e.company_id=$1 ORDER BY e.employee_number`,[companyId])
          : query<any>(`SELECT ('TEAM-' || LPAD(ROW_NUMBER() OVER (ORDER BY e.employee_number)::text,3,'0')) AS ref,
                               ('Team member ' || LPAD(ROW_NUMBER() OVER (ORDER BY e.employee_number)::text,2,'0')) AS employee,
                               e.department,e.position,b.name AS branch,e.status
                          FROM employees e LEFT JOIN branches b ON b.id=e.branch_id
                         WHERE e.company_id=$1 ORDER BY e.employee_number`,[companyId]),
        canViewSensitive
          ? query<any>(`SELECT period_start::text AS from,period_end::text AS to,status,employee_count::text AS employees,
                               gross_pay::text AS gross,net_pay::text AS net
                          FROM payroll_runs WHERE company_id=$1 ORDER BY period_start DESC`,[companyId])
          : Promise.resolve({rows:[] as any[]}),
      ]);
      const departments = new Set(employees.rows.map((row:any)=>row.department).filter(Boolean));
      return {
        title:"HR & Payroll",
        description:canViewSensitive
          ? "Synthetic employee directory and sample payroll summaries. Employee credentials and private HR settings are not exposed."
          : "A limited employee directory for the synthetic company. Names and personal HR records are anonymised; payroll values, payslips and HR administration are hidden for this role.",
        stats:[
          {label:"Active team",value:String(employees.rows.filter((r:any)=>r.status==="active").length),hint:"Synthetic employee directory"},
          {label:"Departments",value:String(departments.size),hint:"Across the sample company"},
          {label:"Branches",value:"3",hint:"Lae · Port Moresby · Goroka"},
          ...(canViewSensitive ? [{label:"Payroll periods",value:String(payroll.rows.length),hint:"Aggregate demo payroll"}] : []),
        ],
        tables:[
          {title:"Demo employee directory",description:"Fictional people records for workspace testing",columns:[
            {key:"ref",label:"Employee",emphasis:true},{key:"employee",label:"Name"},{key:"department",label:"Department"},
            {key:"position",label:"Position"},{key:"branch",label:"Branch"},{key:"status",label:"Status"}
          ],rows:employees.rows},
          ...(canViewSensitive ? [{title:"Sample payroll periods",description:"Aggregate synthetic payroll figures only",columns:[
            {key:"from",label:"Period from"},{key:"to",label:"Period to"},{key:"employees",label:"Employees",align:"right"},
            {key:"gross",label:"Gross pay",align:"right"},{key:"net",label:"Net pay",align:"right"},{key:"status",label:"Status"}
          ],rows:payroll.rows}] : []),
        ],
      };
    }
    case "customers": {
      const rows = canViewSensitive
        ? await query<any>(`SELECT c.code,c.name,c.status,COUNT(i.id)::text AS invoices,
                                   COALESCE(SUM(i.total_amount-i.paid_amount),0)::text AS balance
                              FROM customers c LEFT JOIN customer_invoices i ON i.customer_id=c.id AND i.status='posted'
                             WHERE c.company_id=$1 GROUP BY c.id,c.code,c.name,c.status ORDER BY c.name`, [companyId])
        : await query<any>(`SELECT c.code,c.name,c.status,COUNT(i.id)::text AS invoices
                              FROM customers c LEFT JOIN customer_invoices i ON i.customer_id=c.id AND i.status='posted'
                             WHERE c.company_id=$1 GROUP BY c.id,c.code,c.name,c.status ORDER BY c.name`, [companyId]);
      return {
        title:"Customers",
        description:canViewSensitive
          ? "Synthetic customer directory with linked demo invoice counts and balances. Contact details and private settings are intentionally omitted."
          : "Browse the synthetic customer directory and document counts. Customer contact details and account balances are hidden for this role.",
        stats:[
          {label:"Customer records",value:String(rows.rows.length),hint:"Fictional demo customers"},
          {label:"With invoices",value:String(rows.rows.filter((r:any)=>number(r.invoices)>0).length),hint:"Linked synthetic documents"},
          ...(canViewSensitive ? [{label:"Open balances",value:money(rows.rows.reduce((sum:number,r:any)=>sum+number(r.balance),0)),hint:"Demo accounts receivable"}] : []),
        ],
        tables:[{title:"Customer directory",description:"Public-safe fields from the test tenant",columns:canViewSensitive ? [
          {key:"code",label:"Customer code",emphasis:true},{key:"name",label:"Customer"},{key:"invoices",label:"Invoices",align:"right"},
          {key:"balance",label:"Open balance",align:"right"},{key:"status",label:"Status"}
        ] : [
          {key:"code",label:"Customer code",emphasis:true},{key:"name",label:"Customer"},{key:"invoices",label:"Invoices",align:"right"},{key:"status",label:"Status"}
        ],rows:rows.rows}],
      };
    }
    case "suppliers": {
      const rows = canViewSensitive
        ? await query<any>(`SELECT s.code,s.name,s.status,COUNT(sb.id)::text AS bills,
                                   COALESCE(SUM(sb.total_amount-sb.paid_amount),0)::text AS balance
                              FROM suppliers s LEFT JOIN supplier_bills sb ON sb.supplier_id=s.id AND sb.status='posted'
                             WHERE s.company_id=$1 GROUP BY s.id,s.code,s.name,s.status ORDER BY s.name`, [companyId])
        : await query<any>(`SELECT s.code,s.name,s.status,COUNT(sb.id)::text AS bills
                              FROM suppliers s LEFT JOIN supplier_bills sb ON sb.supplier_id=s.id AND sb.status='posted'
                             WHERE s.company_id=$1 GROUP BY s.id,s.code,s.name,s.status ORDER BY s.name`, [companyId]);
      return {
        title:"Suppliers",
        description:canViewSensitive
          ? "Synthetic supplier directory with linked demo bill totals. Bank details, contacts and payment settings are not exposed."
          : "Browse synthetic supplier records and linked bill counts. Supplier contacts, bank information, payment settings and balances are hidden for this role.",
        stats:[
          {label:"Supplier records",value:String(rows.rows.length),hint:"Fictional demo suppliers"},
          {label:"With bills",value:String(rows.rows.filter((r:any)=>number(r.bills)>0).length),hint:"Linked synthetic documents"},
          ...(canViewSensitive ? [{label:"Open balances",value:money(rows.rows.reduce((sum:number,r:any)=>sum+number(r.balance),0)),hint:"Demo accounts payable"}] : []),
        ],
        tables:[{title:"Supplier directory",description:"Safe synthetic supplier fields",columns:canViewSensitive ? [
          {key:"code",label:"Supplier code",emphasis:true},{key:"name",label:"Supplier"},{key:"bills",label:"Bills",align:"right"},
          {key:"balance",label:"Open balance",align:"right"},{key:"status",label:"Status"}
        ] : [
          {key:"code",label:"Supplier code",emphasis:true},{key:"name",label:"Supplier"},{key:"bills",label:"Bills",align:"right"},{key:"status",label:"Status"}
        ],rows:rows.rows}],
      };
    }
    case "warehouses": {
      const rows = canViewSensitive
        ? await query<any>(`SELECT w.code,w.name AS warehouse,b.name AS branch,w.location,
                                   COUNT(DISTINCT ib.product_id)::text AS product_lines,
                                   COALESCE(SUM(ib.quantity_on_hand*ib.average_unit_cost),0)::text AS stock_value
                              FROM warehouses w LEFT JOIN branches b ON b.id=w.branch_id
                              LEFT JOIN inventory_balances ib ON ib.warehouse_id=w.id AND ib.company_id=w.company_id
                             WHERE w.company_id=$1 AND w.is_active
                             GROUP BY w.id,w.code,w.name,b.name,w.location ORDER BY w.name`, [companyId])
        : await query<any>(`SELECT w.code,w.name AS warehouse,b.name AS branch,w.location,
                                   COUNT(DISTINCT ib.product_id)::text AS product_lines
                              FROM warehouses w LEFT JOIN branches b ON b.id=w.branch_id
                              LEFT JOIN inventory_balances ib ON ib.warehouse_id=w.id AND ib.company_id=w.company_id
                             WHERE w.company_id=$1 AND w.is_active
                             GROUP BY w.id,w.code,w.name,b.name,w.location ORDER BY w.name`, [companyId]);
      return {
        title:"Warehouses",
        description:canViewSensitive
          ? "Sample warehouse directory and branch stock valuation for the synthetic company."
          : "Browse warehouse locations, branches and product-line counts. Stock valuation and unit-cost information are hidden for this role.",
        stats:[
          {label:"Active warehouses",value:String(rows.rows.length),hint:"Across demo branches"},
          ...(canViewSensitive ? [{label:"Total stock value",value:money(rows.rows.reduce((sum:number,r:any)=>sum+number(r.stock_value),0)),hint:"Synthetic valuation"}] : []),
          {label:"Branches served",value:String(new Set(rows.rows.map((r:any)=>r.branch)).size),hint:"Sample locations"},
        ],
        tables:[{title:"Warehouse locations",description:"Warehouse and stock summary",columns:canViewSensitive ? [
          {key:"code",label:"Code",emphasis:true},{key:"warehouse",label:"Warehouse"},{key:"branch",label:"Branch"},
          {key:"location",label:"Location"},{key:"product_lines",label:"Product lines",align:"right"},{key:"stock_value",label:"Stock value",align:"right"}
        ] : [
          {key:"code",label:"Code",emphasis:true},{key:"warehouse",label:"Warehouse"},{key:"branch",label:"Branch"},
          {key:"location",label:"Location"},{key:"product_lines",label:"Product lines",align:"right"}
        ],rows:rows.rows}],
      };
    }
    case "reports": {
      if (canViewSensitive) {
        const [overview,trend,branchData,events] = await Promise.all([
          query<any>(`SELECT
            (SELECT COUNT(*) FROM customer_invoices WHERE company_id=$1 AND status='posted')::text AS invoices,
            (SELECT COUNT(*) FROM sales_orders WHERE company_id=$1)::text AS sales_orders,
            (SELECT COUNT(*) FROM products WHERE company_id=$1 AND is_active)::text AS products,
            (SELECT COUNT(*) FROM employees WHERE company_id=$1 AND status='active')::text AS employees,
            (SELECT COALESCE(SUM(quantity_on_hand*average_unit_cost),0) FROM inventory_balances WHERE company_id=$1)::text AS stock_value`,[companyId]),
          query<any>(`SELECT TO_CHAR(m.month_start,'Mon YYYY') AS period,COALESCE(SUM(i.total_amount),0)::text AS revenue
                         FROM generate_series(date_trunc('month',CURRENT_DATE)-interval '5 months',date_trunc('month',CURRENT_DATE),interval '1 month') AS m(month_start)
                         LEFT JOIN customer_invoices i ON i.company_id=$1 AND i.status='posted' AND date_trunc('month',i.invoice_date)=m.month_start
                        GROUP BY m.month_start ORDER BY m.month_start`,[companyId]),
          query<any>(`SELECT b.name AS branch,b.province,
                            (SELECT COUNT(*) FROM employees e WHERE e.company_id=b.company_id AND e.branch_id=b.id AND e.status='active')::text AS employees,
                            (SELECT COALESCE(SUM(ib.quantity_on_hand*ib.average_unit_cost),0) FROM inventory_balances ib WHERE ib.company_id=b.company_id AND ib.branch_id=b.id)::text AS stock_value
                         FROM branches b WHERE b.company_id=$1 AND b.is_active ORDER BY b.name`,[companyId]),
          query<any>(`SELECT a.title,a.detail,a.occurred_at::date::text AS date,b.name AS branch
                         FROM activity_events a LEFT JOIN branches b ON b.id=a.branch_id
                        WHERE a.company_id=$1 ORDER BY a.occurred_at DESC LIMIT 12`,[companyId]),
        ]);
        return {
          title:"Reports",
          description:"Operational snapshots generated from the synthetic demo ERP tables. Charts and totals are informational and cannot be exported from or posted to a live ledger.",
          stats:[
            {label:"Posted invoices",value:overview.rows[0].invoices,hint:"Demo financial documents"},
            {label:"Sales orders",value:overview.rows[0].sales_orders,hint:"Synthetic sales register"},
            {label:"Active products",value:overview.rows[0].products,hint:"Demo inventory"},
            {label:"Inventory value",value:money(overview.rows[0].stock_value),hint:"Read-only stock valuation"},
          ],
          tables:[
            {title:"Monthly revenue",description:"Six-month sample invoice trend",columns:[
              {key:"period",label:"Period",emphasis:true},{key:"revenue",label:"Posted invoice revenue",align:"right"}
            ],rows:trend.rows},
            {title:"Branch operations",description:"Synthetic employee and inventory summary",columns:[
              {key:"branch",label:"Branch",emphasis:true},{key:"province",label:"Province"},{key:"employees",label:"Employees",align:"right"},{key:"stock_value",label:"Stock value",align:"right"}
            ],rows:branchData.rows},
            {title:"Recent activity",description:"Sample operational activity log",columns:[
              {key:"date",label:"Date"},{key:"title",label:"Event",emphasis:true},{key:"detail",label:"Details"},{key:"branch",label:"Branch"}
            ],rows:events.rows},
          ],
        };
      }

      const [overview,trend,branchData,events] = await Promise.all([
        query<any>(`SELECT
          (SELECT COUNT(*) FROM customer_invoices WHERE company_id=$1 AND status='posted')::text AS invoices,
          (SELECT COUNT(*) FROM sales_orders WHERE company_id=$1)::text AS sales_orders,
          (SELECT COUNT(*) FROM products WHERE company_id=$1 AND is_active)::text AS products,
          (SELECT COUNT(*) FROM employees WHERE company_id=$1 AND status='active')::text AS employees`,[companyId]),
        query<any>(`SELECT TO_CHAR(m.month_start,'Mon YYYY') AS period,COUNT(i.id)::text AS documents
                       FROM generate_series(date_trunc('month',CURRENT_DATE)-interval '5 months',date_trunc('month',CURRENT_DATE),interval '1 month') AS m(month_start)
                       LEFT JOIN customer_invoices i ON i.company_id=$1 AND i.status='posted' AND date_trunc('month',i.invoice_date)=m.month_start
                      GROUP BY m.month_start ORDER BY m.month_start`,[companyId]),
        query<any>(`SELECT b.name AS branch,b.province,
                          (SELECT COUNT(*) FROM employees e WHERE e.company_id=b.company_id AND e.branch_id=b.id AND e.status='active')::text AS employees
                     FROM branches b WHERE b.company_id=$1 AND b.is_active ORDER BY b.name`,[companyId]),
        query<any>(`SELECT a.title,a.occurred_at::date::text AS date,b.name AS branch
                     FROM activity_events a LEFT JOIN branches b ON b.id=a.branch_id
                    WHERE a.company_id=$1 ORDER BY a.occurred_at DESC LIMIT 12`,[companyId]),
      ]);
      return {
        title:"Reports",
        description:"Operational reporting for the synthetic company. Monetary charts, payroll information, employee names and financial balances are hidden for this role.",
        stats:[
          {label:"Posted invoice records",value:overview.rows[0].invoices,hint:"Document count only"},
          {label:"Sales orders",value:overview.rows[0].sales_orders,hint:"Synthetic sales register"},
          {label:"Active products",value:overview.rows[0].products,hint:"Demo inventory"},
          {label:"Active employees",value:overview.rows[0].employees,hint:"Company headcount"},
        ],
        tables:[
          {title:"Monthly document activity",description:"Number of posted invoice documents by month, not monetary value",columns:[
            {key:"period",label:"Period",emphasis:true},{key:"documents",label:"Posted documents",align:"right"}
          ],rows:trend.rows},
          {title:"Branch operations",description:"Synthetic employee headcount by branch",columns:[
            {key:"branch",label:"Branch",emphasis:true},{key:"province",label:"Province"},{key:"employees",label:"Employees",align:"right"}
          ],rows:branchData.rows},
          {title:"Recent activity",description:"Operational event titles and dates",columns:[
            {key:"date",label:"Date"},{key:"title",label:"Event",emphasis:true},{key:"branch",label:"Branch"}
          ],rows:events.rows},
        ],
      };
    }
  }
}
