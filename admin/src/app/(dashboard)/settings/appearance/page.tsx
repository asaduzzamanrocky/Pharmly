"use client";

import { useState } from "react";
import { Button } from "@/components/ui/button";
import { Save, Sun, Moon, Monitor, Palette } from "lucide-react";
import { cn } from "@/lib/utils";

export default function AppearanceSettingsPage() {
  const [theme, setTheme] = useState("light");
  const [primaryColor, setPrimaryColor] = useState("#003032");
  const [accentColor, setAccentColor] = useState("#C9F15A");
  const [sidebarStyle, setSidebarStyle] = useState("dark");
  const [compactMode, setCompactMode] = useState(false);
  const [showAnimations, setShowAnimations] = useState(true);
  const [fontSize, setFontSize] = useState("medium");

  const themes = [
    { id: "light", name: "Light", icon: Sun, desc: "Clean and bright interface" },
    { id: "dark", name: "Dark", icon: Moon, desc: "Easy on the eyes in low light" },
    { id: "system", name: "System", icon: Monitor, desc: "Follow your device settings" },
  ];

  const presetColors = [
    { name: "Teal", primary: "#003032", accent: "#C9F15A" },
    { name: "Blue", primary: "#1E3A5F", accent: "#60A5FA" },
    { name: "Purple", primary: "#4C1D95", accent: "#A78BFA" },
    { name: "Green", primary: "#14532D", accent: "#4ADE80" },
    { name: "Red", primary: "#7F1D1D", accent: "#F87171" },
  ];

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Appearance Settings</h1>
          <p className="text-muted-foreground mt-1">Customize the look and feel of your dashboard</p>
        </div>
        <Button><Save className="h-4 w-4 mr-2" /> Save Changes</Button>
      </div>

      <div className="bg-card rounded-xl border border-border p-6 space-y-6">
        <h2 className="font-semibold text-foreground text-lg">Theme</h2>
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
          {themes.map((t) => {
            const Icon = t.icon;
            return (
              <button key={t.id} onClick={() => setTheme(t.id)} className={cn("p-4 rounded-xl border-2 text-left transition-all", theme === t.id ? "border-primary bg-primary/5" : "border-border hover:border-primary/20")}>
                <Icon className={cn("h-6 w-6 mb-2", theme === t.id ? "text-primary" : "text-muted-foreground")} />
                <p className="text-sm font-medium text-foreground">{t.name}</p>
                <p className="text-xs text-muted-foreground mt-0.5">{t.desc}</p>
              </button>
            );
          })}
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-6 space-y-6">
        <div className="flex items-center gap-2">
          <Palette className="h-5 w-5 text-primary" />
          <h2 className="font-semibold text-foreground text-lg">Colors</h2>
        </div>
        <div>
          <p className="text-sm font-medium text-foreground mb-3">Preset Themes</p>
          <div className="flex flex-wrap gap-3">
            {presetColors.map((c) => (
              <button key={c.name} onClick={() => { setPrimaryColor(c.primary); setAccentColor(c.accent); }} className={cn("flex items-center gap-2 px-3 py-2 rounded-lg border-2 transition-all", primaryColor === c.primary ? "border-primary" : "border-border hover:border-primary/20")}>
                <div className="flex gap-1">
                  <div className="w-5 h-5 rounded-full" style={{ backgroundColor: c.primary }} />
                  <div className="w-5 h-5 rounded-full" style={{ backgroundColor: c.accent }} />
                </div>
                <span className="text-sm text-foreground">{c.name}</span>
              </button>
            ))}
          </div>
        </div>
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">Primary Color</label>
            <div className="flex items-center gap-2">
              <input type="color" value={primaryColor} onChange={(e) => setPrimaryColor(e.target.value)} className="w-10 h-10 rounded-lg border border-border cursor-pointer" />
              <input type="text" value={primaryColor} onChange={(e) => setPrimaryColor(e.target.value)} className="flex-1 px-3 py-2.5 rounded-lg border border-border bg-background text-sm font-mono focus:outline-none focus:ring-2 focus:ring-accent/30" />
            </div>
          </div>
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">Accent Color</label>
            <div className="flex items-center gap-2">
              <input type="color" value={accentColor} onChange={(e) => setAccentColor(e.target.value)} className="w-10 h-10 rounded-lg border border-border cursor-pointer" />
              <input type="text" value={accentColor} onChange={(e) => setAccentColor(e.target.value)} className="flex-1 px-3 py-2.5 rounded-lg border border-border bg-background text-sm font-mono focus:outline-none focus:ring-2 focus:ring-accent/30" />
            </div>
          </div>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-6 space-y-6">
        <h2 className="font-semibold text-foreground text-lg">Layout</h2>
        <div className="space-y-4">
          <div className="flex items-center justify-between p-3 rounded-lg hover:bg-muted/30">
            <div>
              <p className="text-sm font-medium text-foreground">Compact Mode</p>
              <p className="text-xs text-muted-foreground">Reduce spacing and padding throughout the interface</p>
            </div>
            <button onClick={() => setCompactMode(!compactMode)} className="relative">
              <div className={`w-11 h-6 rounded-full transition-colors ${compactMode ? "bg-primary" : "bg-border"}`} />
              <div className={`absolute left-0.5 top-0.5 w-5 h-5 rounded-full bg-white transition-transform ${compactMode ? "translate-x-5" : ""}`} />
            </button>
          </div>
          <div className="flex items-center justify-between p-3 rounded-lg hover:bg-muted/30">
            <div>
              <p className="text-sm font-medium text-foreground">Show Animations</p>
              <p className="text-xs text-muted-foreground">Enable smooth transitions and animations</p>
            </div>
            <button onClick={() => setShowAnimations(!showAnimations)} className="relative">
              <div className={`w-11 h-6 rounded-full transition-colors ${showAnimations ? "bg-primary" : "bg-border"}`} />
              <div className={`absolute left-0.5 top-0.5 w-5 h-5 rounded-full bg-white transition-transform ${showAnimations ? "translate-x-5" : ""}`} />
            </button>
          </div>
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">Font Size</label>
            <div className="flex gap-2">
              {["small", "medium", "large"].map((size) => (
                <button key={size} onClick={() => setFontSize(size)} className={cn("px-4 py-2 rounded-lg text-sm font-medium transition-colors capitalize", fontSize === size ? "bg-accent text-accent-foreground" : "bg-muted text-muted-foreground hover:bg-muted/80")}>{size}</button>
              ))}
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
