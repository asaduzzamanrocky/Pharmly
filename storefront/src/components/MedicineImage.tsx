"use client";

import MedicinePlaceholder from "@/components/MedicinePlaceholder";
import { useI18n } from "@/lib/i18n";
import type { Product } from "@/lib/types";

/**
 * The approved picture of a medicine, or the drawing for its dosage form. The box has a fixed 4:3 shape and the picture carries its real width and
 * height, so nothing moves when it loads. Pictures load lazily, in the size the screen needs, as AVIF or WebP where the browser can (srcset).
 * On a product page a picture whose licence asks for credit shows the credit line, and a generic illustration says that it is one.
 */
export default function MedicineImage({ p, size = "card", eager = false }: { p: Pick<Product, "image" | "dosage_form" | "name">; size?: "card" | "page"; eager?: boolean }) {
  const { t } = useI18n();
  const box = size === "card" ? "w-full aspect-[4/3]" : "w-full aspect-[4/3] md:max-w-[18rem]";
  const sizes = size === "card" ? "(min-width: 768px) 220px, 45vw" : "(min-width: 768px) 288px, 90vw";
  const credit = p.image?.attribution;
  const picture = (
    <div className={`${box} bg-muted flex items-center justify-center overflow-hidden`} data-testid="medicine-image">
      {p.image ? (
        <picture className="block h-full w-full">
          {p.image.sources?.map((s) => <source key={s.type} type={s.type} srcSet={s.srcset} sizes={sizes} />)}
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img
            src={p.image.src}
            srcSet={p.image.srcset}
            sizes={sizes}
            width={p.image.width}
            height={p.image.height}
            alt={p.image.alt}
            loading={eager ? "eager" : "lazy"}
            decoding="async"
            className="h-full w-full object-contain bg-white"
            data-testid="medicine-photo"
          />
        </picture>
      ) : (
        <MedicinePlaceholder form={p.dosage_form} className="h-4/5 w-4/5" />
      )}
    </div>
  );
  if (size === "card" || !p.image || (!credit && !p.image.illustrative)) return picture;

  return (
    <figure className="md:max-w-[18rem]">
      {picture}
      <figcaption className="mt-1 space-y-0.5 text-xs text-muted-foreground">
        {p.image.illustrative && <p data-testid="illustrative-note">{p.image.note}</p>}
        {credit && (
          <p data-testid="photo-credit">
            {t("photo.credit")}: {credit.text}
            {credit.url && (
              <>
                {" · "}
                <a href={credit.url} target="_blank" rel="noreferrer noopener" className="underline">{t("photo.source")}</a>
              </>
            )}
            {credit.licence_url && (
              <>
                {" · "}
                <a href={credit.licence_url} target="_blank" rel="license noreferrer noopener" className="underline">{credit.licence}</a>
              </>
            )}
          </p>
        )}
      </figcaption>
    </figure>
  );
}
