import Link from "next/link";

/** One line above the header on every page (the first "announcement" section of the config). The server already left it out outside its dates. */
export default function AnnouncementBar({ text, link }: { text: string; link: string | null }) {
  const body = <span className="sf-announcement__text">{text}</span>;
  const href = link && /^(\/(?!\/)|https?:\/\/|tel:|mailto:)/i.test(link) ? link : null;
  return (
    <div data-section="announcement" className="sf-announcement bg-accent text-accent-foreground text-center text-sm px-4 py-1.5" data-testid="announcement-bar">
      {href ? (
        /^\//.test(href) ? (
          <Link href={href} className="hover:underline">{body}</Link>
        ) : (
          <a href={href} rel="noopener noreferrer" className="hover:underline">{body}</a>
        )
      ) : (
        body
      )}
    </div>
  );
}
