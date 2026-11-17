"use client";

import * as React from "react";
import { Slot } from "@radix-ui/react-slot";
import { cva, type VariantProps } from "class-variance-authority";
import { cn } from "@/lib/utils";

const buttonVariants = cva(
  "inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-lg text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg]:size-4 [&_svg]:shrink-0",
  {
    variants: {
      variant: {
        default:
          "bg-[#C9F15A] text-[#003032] hover:bg-[#b8e04f] shadow-sm",
        destructive:
          "bg-destructive text-white hover:bg-destructive/90 shadow-sm",
        outline:
          "border border-[#E8ECEB] dark:border-[#C9F15A]/40 bg-white dark:bg-transparent text-[#003032] dark:text-[#C9F15A] hover:bg-[#F1F3F2] dark:hover:bg-[#C9F15A]/10 shadow-sm",
        secondary:
          "bg-[#F1F3F2] dark:bg-[#C9F15A]/15 text-[#003032] dark:text-[#C9F15A] hover:bg-[#E8ECEB] dark:hover:bg-[#C9F15A]/25",
        ghost:
          "text-[#003032] dark:text-[#C9F15A] hover:bg-[#F1F3F2] dark:hover:bg-[#C9F15A]/10",
        link:
          "text-[#003032] dark:text-[#C9F15A] underline-offset-4 hover:underline",
        accent:
          "bg-[#C9F15A] text-[#003032] hover:bg-[#b8e04f] dark:hover:bg-[#a8cf45] font-semibold shadow-sm",
      },
      size: {
        sm: "h-8 rounded-md px-3 text-xs",
        default: "h-10 px-4 py-2",
        lg: "h-12 rounded-lg px-8 text-base",
        icon: "h-10 w-10",
      },
    },
    defaultVariants: {
      variant: "default",
      size: "default",
    },
  }
);

export interface ButtonProps
  extends React.ButtonHTMLAttributes<HTMLButtonElement>,
    VariantProps<typeof buttonVariants> {
  asChild?: boolean;
}

const Button = React.forwardRef<HTMLButtonElement, ButtonProps>(
  ({ className, variant, size, asChild = false, ...props }, ref) => {
    const Comp = asChild ? Slot : "button";
    return (
      <Comp
        className={cn(buttonVariants({ variant, size, className }))}
        ref={ref}
        {...props}
      />
    );
  }
);
Button.displayName = "Button";

export { Button, buttonVariants };
