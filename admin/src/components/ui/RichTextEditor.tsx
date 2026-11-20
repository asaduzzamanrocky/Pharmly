"use client";

import { useEffect, useRef } from "react";
import { Bold, Heading2, Italic, Link2, List, Pilcrow } from "lucide-react";

/**
 * A small rich-text box for the content pages: paragraph, heading, bold, italic, bullet list and link. It only produces simple HTML; the server
 * cleans it again on save and on output, so nothing else can get through (scripts, styles, pictures, odd links).
 */
export default function RichTextEditor({ value, onChange, label, testId }: { value: string; onChange: (html: string) => void; label: string; testId?: string }) {
  const box = useRef<HTMLDivElement>(null);
  const last = useRef<string | null>(null);

  // Only a change that did not come from typing here (a load or a reset) is written into the box: otherwise the cursor would jump.
  useEffect(() => {
    if (box.current && value !== last.current) {
      box.current.innerHTML = value;
      last.current = value;
    }
  }, [value]);

  const emit = () => {
    const html = box.current?.innerHTML ?? "";
    last.current = html;
    onChange(html);
  };
  const run = (command: string, arg?: string) => {
    box.current?.focus();
    document.execCommand(command, false, arg);
    emit();
  };
  const link = () => {
    const url = window.prompt("Link address (https://..., mailto:..., or tel:...)", "https://");
    if (url) run("createLink", url);
  };

  const btn = "rounded-md border border-border px-2 py-1 text-xs hover:bg-muted inline-flex items-center gap-1";
  return (
    <div className="space-y-1">
      <div className="flex flex-wrap gap-1" role="toolbar" aria-label={`${label} formatting`}>
        <button type="button" className={btn} onClick={() => run("formatBlock", "p")} aria-label="Paragraph"><Pilcrow className="h-3.5 w-3.5" /> Paragraph</button>
        <button type="button" className={btn} onClick={() => run("formatBlock", "h2")} aria-label="Heading"><Heading2 className="h-3.5 w-3.5" /> Heading</button>
        <button type="button" className={btn} onClick={() => run("bold")} aria-label="Bold"><Bold className="h-3.5 w-3.5" /></button>
        <button type="button" className={btn} onClick={() => run("italic")} aria-label="Italic"><Italic className="h-3.5 w-3.5" /></button>
        <button type="button" className={btn} onClick={() => run("insertUnorderedList")} aria-label="List"><List className="h-3.5 w-3.5" /> List</button>
        <button type="button" className={btn} onClick={link} aria-label="Link"><Link2 className="h-3.5 w-3.5" /> Link</button>
      </div>
      <div
        ref={box}
        contentEditable
        suppressContentEditableWarning
        role="textbox"
        aria-multiline="true"
        aria-label={label}
        data-testid={testId}
        onInput={emit}
        onBlur={emit}
        className="min-h-[12rem] rounded-lg border border-border bg-background p-3 text-sm focus:outline-none focus:ring-2 focus:ring-accent [&_h2]:text-lg [&_h2]:font-bold [&_h2]:mt-3 [&_h3]:font-semibold [&_ul]:list-disc [&_ul]:pl-6 [&_ol]:list-decimal [&_ol]:pl-6 [&_a]:underline [&_a]:text-accent [&_p]:my-2"
      />
    </div>
  );
}
