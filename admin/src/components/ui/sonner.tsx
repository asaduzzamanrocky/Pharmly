"use client";

import { Toaster as Sonner, type ToasterProps } from "sonner";

const Toaster = ({ ...props }: ToasterProps) => {
  return (
    <Sonner
      className="toaster group"
      toastOptions={{
        classNames: {
          toast:
            "group toast group-[.toaster]:bg-white group-[.toaster]:text-[#003032] group-[.toaster]:border-[#E8ECEB] group-[.toaster]:shadow-lg",
          description: "group-[.toast]:text-gray-500",
          actionButton:
            "group-[.toast]:bg-[#003032] group-[.toast]:text-white",
          cancelButton:
            "group-[.toast]:bg-[#F1F3F2] group-[.toast]:text-[#003032]",
        },
      }}
      {...props}
    />
  );
};

export { Toaster };
