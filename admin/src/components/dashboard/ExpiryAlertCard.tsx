import { cn, formatDate, getExpiryStatus } from "@/lib/utils";
import { AlertTriangle, Clock } from "lucide-react";

interface ExpiryAlert {
  id: string;
  medicineName: string;
  batchNumber: string;
  expiryDate: string;
  quantity: number;
}

interface ExpiryAlertCardProps {
  alerts: ExpiryAlert[];
}

export default function ExpiryAlertCard({ alerts }: ExpiryAlertCardProps) {
  return (
    <div className="bg-card rounded-xl border border-border overflow-hidden">
      <div className="px-5 py-4 border-b border-border">
        <div className="flex items-center gap-2">
          <AlertTriangle className="h-4 w-4 text-warning" />
          <h3 className="font-semibold text-foreground">Expiry Alerts</h3>
        </div>
        <p className="text-sm text-muted-foreground mt-0.5">
          Medicines approaching or past expiry
        </p>
      </div>
      <div className="divide-y divide-border max-h-80 overflow-y-auto scrollbar-thin">
        {alerts.map((alert) => {
          const status = getExpiryStatus(alert.expiryDate);
          return (
            <div
              key={alert.id}
              className="flex items-center gap-4 px-5 py-3.5 hover:bg-muted/30 transition-colors"
            >
              <div className="w-10 h-10 rounded-lg bg-warning/10 flex items-center justify-center shrink-0">
                <Clock className="h-5 w-5 text-warning" />
              </div>
              <div className="flex-1 min-w-0">
                <p className="text-sm font-medium text-foreground truncate">
                  {alert.medicineName}
                </p>
                <p className="text-xs text-muted-foreground">
                  Batch: {alert.batchNumber}
                </p>
              </div>
              <div className="text-right shrink-0">
                <span
                  className={cn(
                    "inline-flex items-center px-2 py-0.5 rounded text-xs font-medium",
                    status.color
                  )}
                >
                  {status.label}
                </span>
                <p className="text-xs text-muted-foreground mt-1">
                  {formatDate(alert.expiryDate)}
                </p>
              </div>
            </div>
          );
        })}
      </div>
    </div>
  );
}
