import { AppPageProps } from "@/types";
import { Link, usePage } from "@inertiajs/react";
import { useLayoutEffect, useRef, useState } from "react";
import { useText } from "@/lib/bilingual";

/**
 * Many list pages render the pagination inside the table's horizontal scroll
 * area. Keep it pinned to the visible part of that area, so the summary and
 * page links stay on screen when a wide table scrolls on small screens.
 */
function useVisibleScrollWidth() {
    const ref = useRef<HTMLDivElement>(null);
    const [width, setWidth] = useState<number>();

    useLayoutEffect(() => {
        let scroller = ref.current?.parentElement;
        while (
            scroller &&
            !/(auto|scroll)/.test(getComputedStyle(scroller).overflowX)
        ) {
            scroller = scroller.parentElement;
        }
        if (!scroller) {
            return;
        }
        const measure = () =>
            setWidth(
                scroller.clientWidth -
                    parseFloat(getComputedStyle(scroller).paddingLeft) -
                    parseFloat(getComputedStyle(scroller).paddingRight),
            );
        measure();
        const observer = new ResizeObserver(measure);
        observer.observe(scroller);
        return () => observer.disconnect();
    }, []);

    return { ref, width };
}

export const Pagination = ({ items }) => {
    const { t } = useText();
    const { translations } = usePage<AppPageProps>().props;
    const common = {
        Showing: "Showing",
        to: "to",
        from_total: "of",
        entries: "entries",
        ...(translations as { common?: Record<string, string> } | undefined)
            ?.common,
    };
    const { ref, width } = useVisibleScrollWidth();

    if (!items || !items.total) {
        return null;
    }

    return (
        <div
            ref={ref}
            style={width ? { width } : undefined}
            className="sticky left-0 flex max-w-full flex-col items-center justify-between gap-3 text-sm text-muted-foreground sm:flex-row"
        >
            <p>
                {common.Showing}{" "}
                <strong className="text-foreground">{items.from}</strong>{" "}
                {common.to}{" "}
                <strong className="text-foreground">{items.to}</strong>{" "}
                {common.from_total}{" "}
                <strong className="text-foreground">{items.total}</strong>{" "}
                {common.entries}
            </p>
            <nav
                aria-label={t("Pagination", "পাতা")}
                className="flex flex-wrap justify-center gap-1"
            >
                {items.links.map((link, index) => (
                    <Link
                        className={`min-w-9 rounded-md border px-3 py-1.5 text-center transition-colors ${
                            link.active
                                ? "border-transparent bg-[var(--btn-base-color)] text-white hover:bg-[var(--btn-base-hover-color)]"
                                : link.url
                                  ? "border-border bg-card text-foreground hover:bg-muted"
                                  : "pointer-events-none border-border text-muted-foreground opacity-60"
                        }`}
                        href={link.url || "#"}
                        key={index}
                        preserveScroll
                        dangerouslySetInnerHTML={{
                            __html: link.label
                                .replace("Previous", t("Previous", "আগের"))
                                .replace("Next", t("Next", "পরের")),
                        }}
                    />
                ))}
            </nav>
        </div>
    );
};
