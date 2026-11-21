import type { CfgImage } from "@/lib/types";

/**
 * A picture from the storefront config: AVIF first when there is one, then WebP / JPEG, the real width and height (no layout shift), alt text, and a tiny
 * blurred copy behind it while it loads. Only the first picture of the page is eager (and gets high fetch priority); everything else loads lazily.
 */
export default function Picture({ image, sizes, className, eager = false, rounded = false }: { image: CfgImage; sizes: string; className?: string; eager?: boolean; rounded?: boolean }) {
  return (
    <picture>
      {image.avif_srcset && <source type="image/avif" srcSet={image.avif_srcset} sizes={sizes} />}
      {/* eslint-disable-next-line @next/next/no-img-element */}
      <img
        src={image.src}
        srcSet={image.srcset}
        sizes={sizes}
        width={image.width}
        height={image.height}
        alt={image.alt}
        loading={eager ? "eager" : "lazy"}
        decoding={eager ? "sync" : "async"}
        {...(eager ? { fetchPriority: "high" as const } : {})}
        className={className}
        style={image.blur ? { backgroundImage: `url("${image.blur}")`, backgroundSize: "cover", backgroundPosition: "center", ...(rounded ? { borderRadius: "0.5rem" } : {}) } : undefined}
      />
    </picture>
  );
}
