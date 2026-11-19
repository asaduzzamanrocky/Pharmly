// Types and labels for online store orders and prescriptions. They mirror /api/online-orders and /api/prescriptions.

export type OrderStatus = "pending" | "on_hold" | "confirmed" | "packed" | "shipped" | "delivered" | "cancelled";

export const ORDER_STATUS: Record<OrderStatus, { label: string; color: string }> = {
  pending: { label: "Pending", color: "bg-warning/10 text-warning border-warning/20" },
  on_hold: { label: "On hold (prescription)", color: "bg-destructive/10 text-destructive border-destructive/20" },
  confirmed: { label: "Confirmed", color: "bg-info/10 text-info border-info/20" },
  packed: { label: "Packed", color: "bg-info/10 text-info border-info/20" },
  shipped: { label: "Shipped", color: "bg-accent/10 text-accent border-accent/20" },
  delivered: { label: "Delivered", color: "bg-success/10 text-success border-success/20" },
  cancelled: { label: "Cancelled", color: "bg-muted text-muted-foreground border-border" },
};

export const PAYMENT_LABEL: Record<string, string> = {
  cod: "Cash on delivery",
  bkash: "bKash",
  nagad: "Nagad",
  sslcommerz: "Card / SSLCommerz",
};

export interface OrderRow {
  id: number;
  order_no: string;
  status: OrderStatus;
  placed_at: string;
  total: string;
  payment_method: string;
  payment_status: string;
  delivery_option: "delivery" | "pickup";
  requires_prescription: boolean;
  items_count: number;
  customer: { id: number; name: string; phone: string };
  /** True for a Manager looking at a prescription order: only order_no, total and status are sent. */
  restricted?: boolean | "delivery";
  /** Delivery users: cash the rider collects (0.00 when nothing is due). */
  cod_amount?: string;
}

export interface PrescriptionInfo {
  id: number;
  status: "pending" | "verified" | "rejected";
  doctor_name: string | null;
  issued_date: string | null;
  uploaded_at: string;
  reject_reason: string | null;
}

export interface OrderDetail {
  id: number;
  /** "delivery" = the Delivery-role view (no invoice for that role). */
  restricted?: boolean | "delivery";
  /** Delivery users: cash the rider collects (0.00 when nothing is due). */
  cod_amount?: string;
  order_no: string;
  status: OrderStatus;
  placed_at: string;
  subtotal: string;
  tax_total: string;
  delivery_fee: string;
  total: string;
  payment: { method: string; status: string; reference: string | null };
  delivery_option: "delivery" | "pickup";
  address: { recipient_name: string; recipient_phone: string; address_line: string; area: string; city: string } | null;
  note: string | null;
  requires_prescription: boolean;
  items: { id: number; name: string; sale_unit: string; quantity: number; base_qty: number; unit_price: string; line_total: string; tax_amount: string }[];
  delivery: { courier: string; tracking_no: string | null; status: string } | null;
  prescriptions: PrescriptionInfo[];
  customer: { id: number; name: string; phone: string };
  batches: { item: string; batch_no: string; expiry_date: string; base_qty: number }[];
  cancel_reason: string | null;
  refund: { amount: string; method: string; reference: string | null; note: string | null; by: string | null; at: string } | null;
}

export interface PrescriptionRow extends PrescriptionInfo {
  mime: string;
  original_name: string | null;
  verified_by: string | null;
  /** What the prescription reader suggested (saved after a pharmacist approved it in the Agent Inbox). Not a verification. */
  agent_reading: {
    doctor: string | null;
    medicines: { written: { text?: string; strength?: string | null; instructions?: string | null }; matches: { id: number; name: string; in_stock: boolean; is_controlled: boolean }[] }[];
    unclear: string[];
  } | null;
  order: { id: number; order_no: string; status: OrderStatus } | null;
  customer: { id: number; name: string; phone: string };
}
