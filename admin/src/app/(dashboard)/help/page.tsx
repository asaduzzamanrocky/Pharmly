"use client";

import { useState } from "react";
import { cn } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Search, Book, HelpCircle, MessageSquare, Phone, Mail, ExternalLink, ChevronRight, ChevronDown, FileText, Video, Download } from "lucide-react";

const faqCategories = [
  {
    category: "Getting Started",
    items: [
      { q: "How do I add a new medicine to inventory?", a: "Navigate to Inventory > Medicines and click 'Add Medicine'. Fill in the required fields including name, generic name, SKU, barcode, category, and pricing information." },
      { q: "How do I process a sale at the POS?", a: "Go to Sales > POS. Search for medicines or click on products to add them to the cart. Proceed to checkout when ready and select the payment method." },
      { q: "How do I create a purchase order?", a: "Navigate to Purchases > Orders and click 'New Order'. Select the supplier, add medicines, set quantities and prices, then submit for approval." },
    ],
  },
  {
    category: "Inventory Management",
    items: [
      { q: "How do I record a stock adjustment?", a: "Go to Inventory > Adjustments and click 'New Adjustment'. Select the medicine, choose the adjustment type (addition, subtraction, damage, or expiry), and enter the reason." },
      { q: "How do I transfer stock between branches?", a: "Navigate to Inventory > Transfers and click 'New Transfer'. Select the source and destination branches, choose the medicine, and specify the quantity." },
      { q: "How do I generate barcodes for medicines?", a: "Go to Inventory > Barcodes. You can generate barcodes individually or in bulk. Print them using a label printer or download as PDF." },
    ],
  },
  {
    category: "Financial",
    items: [
      { q: "How do I record an expense?", a: "Navigate to Finance > Expenses and click 'Add Expense'. Enter the category, description, amount, and payment method." },
      { q: "How do I close the cash register?", a: "Go to Finance > Cash Register and click 'Close Register'. Count the physical cash and enter the closing balance. The system will calculate any discrepancies." },
      { q: "How do I view profit and loss reports?", a: "Navigate to Reports > Profit & Loss. Select the date range to view your revenue, COGS, expenses, and net profit." },
    ],
  },
];

export default function HelpPage() {
  const [search, setSearch] = useState("");
  const [openFaq, setOpenFaq] = useState<string | null>(null);
  const [activeCategory, setActiveCategory] = useState("all");

  const filteredFaqs = faqCategories
    .filter((cat) => activeCategory === "all" || cat.category === activeCategory)
    .map((cat) => ({
      ...cat,
      items: cat.items.filter(
        (item) =>
          item.q.toLowerCase().includes(search.toLowerCase()) ||
          item.a.toLowerCase().includes(search.toLowerCase())
      ),
    }))
    .filter((cat) => cat.items.length > 0);

  return (
    <div className="space-y-6">
      <div className="text-center py-4">
        <h1 className="text-2xl font-bold text-foreground">Help &amp; Support</h1>
        <p className="text-muted-foreground mt-1">Find answers to common questions or contact our support team</p>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="relative">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
          <input type="text" placeholder="Search help articles and FAQs..." value={search} onChange={(e) => setSearch(e.target.value)} className="w-full pl-9 pr-4 py-3 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" />
        </div>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        {[
          { icon: Book, title: "Documentation", desc: "Detailed user guides", color: "bg-primary/10 text-primary" },
          { icon: Video, title: "Video Tutorials", desc: "Step-by-step walkthroughs", color: "bg-success/10 text-success" },
          { icon: MessageSquare, title: "Live Chat", desc: "Chat with support team", color: "bg-info/10 text-info" },
          { icon: Phone, title: "Call Us", desc: "+1-555-SUPPORT", color: "bg-warning/10 text-warning" },
        ].map((item) => (
          <div key={item.title} className="bg-card rounded-xl border border-border p-5 hover:shadow-sm transition-shadow cursor-pointer">
            <div className={cn("w-10 h-10 rounded-lg flex items-center justify-center mb-3", item.color)}><item.icon className="h-5 w-5" /></div>
            <h3 className="font-semibold text-foreground">{item.title}</h3>
            <p className="text-xs text-muted-foreground mt-0.5">{item.desc}</p>
          </div>
        ))}
      </div>

      <div className="flex flex-wrap gap-2">
        <button onClick={() => setActiveCategory("all")} className={cn("px-3 py-1.5 text-xs font-medium rounded-full transition-colors", activeCategory === "all" ? "bg-accent text-accent-foreground" : "bg-muted text-muted-foreground hover:bg-muted/80")}>All</button>
        {faqCategories.map((cat) => (
          <button key={cat.category} onClick={() => setActiveCategory(cat.category)} className={cn("px-3 py-1.5 text-xs font-medium rounded-full transition-colors", activeCategory === cat.category ? "bg-accent text-accent-foreground" : "bg-muted text-muted-foreground hover:bg-muted/80")}>{cat.category}</button>
        ))}
      </div>

      <div className="space-y-4">
        {filteredFaqs.map((cat) => (
          <div key={cat.category} className="bg-card rounded-xl border border-border overflow-hidden">
            <div className="px-5 py-4 border-b border-border">
              <h2 className="font-semibold text-foreground">{cat.category}</h2>
            </div>
            <div className="divide-y divide-border">
              {cat.items.map((item) => (
                <div key={item.q}>
                  <button onClick={() => setOpenFaq(openFaq === item.q ? null : item.q)} className="w-full flex items-center justify-between px-5 py-4 text-left hover:bg-muted/30 transition-colors">
                    <span className="text-sm font-medium text-foreground pr-4">{item.q}</span>
                    {openFaq === item.q ? <ChevronDown className="h-4 w-4 text-muted-foreground shrink-0" /> : <ChevronRight className="h-4 w-4 text-muted-foreground shrink-0" />}
                  </button>
                  {openFaq === item.q && (
                    <div className="px-5 pb-4">
                      <p className="text-sm text-muted-foreground leading-relaxed">{item.a}</p>
                    </div>
                  )}
                </div>
              ))}
            </div>
          </div>
        ))}
      </div>

      <div className="bg-card rounded-xl border border-border p-6 text-center">
        <Mail className="h-8 w-8 text-muted-foreground mx-auto mb-3" />
        <h2 className="font-semibold text-foreground">Still need help?</h2>
        <p className="text-sm text-muted-foreground mt-1 mb-4">Our support team is available Monday-Friday, 9AM-6PM EST</p>
        <Button variant="outline"><Mail className="h-4 w-4 mr-2" /> Contact Support</Button>
      </div>
    </div>
  );
}
