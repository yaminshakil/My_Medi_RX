import { useText } from "@/lib/bilingual";
import { cn } from "@/lib/utils";
import { Link, usePage } from "@inertiajs/react";
import {
    CircleCheck,
    Info,
    type LucideIcon,
    Megaphone,
    TriangleAlert,
    X,
} from "lucide-react";
import { useState } from "react";

type Announcement = {
    id: number;
    title: string;
    body: string;
    level: string;
    link: string | null;
};

const LOOKS: Record<string, [LucideIcon, string]> = {
    info: [
        Info,
        "border-sky-300 bg-sky-50 text-sky-950 dark:border-sky-800 dark:bg-sky-950 dark:text-sky-100",
    ],
    success: [
        CircleCheck,
        "border-emerald-300 bg-emerald-50 text-emerald-950 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-100",
    ],
    warning: [
        TriangleAlert,
        "border-amber-300 bg-amber-50 text-amber-950 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100",
    ],
    critical: [
        Megaphone,
        "border-rose-300 bg-rose-50 text-rose-950 dark:border-rose-800 dark:bg-rose-950 dark:text-rose-100",
    ],
};

const KEY = "closed-announcements";

function readClosed(): number[] {
    try {
        return JSON.parse(localStorage.getItem(KEY) ?? "[]");
    } catch {
        return [];
    }
}

/** Notices from the administrators; closing one hides it on this device. */
export function AnnouncementBanner() {
    const { t } = useText();
    const { banners = [] } = usePage().props as unknown as {
        banners?: Announcement[];
    };
    const [closed, setClosed] = useState(readClosed);
    const shown = banners.filter((item) => !closed.includes(item.id));

    if (shown.length === 0) {
        return null;
    }

    const close = (id: number) => {
        const next = [...closed, id].slice(-50);
        setClosed(next);

        try {
            localStorage.setItem(KEY, JSON.stringify(next));
        } catch {
            // Private browsing: it stays closed until the page reloads.
        }
    };

    return (
        <div className="space-y-2 px-4 pt-4 sm:px-6">
            {shown.map((item) => {
                const [Icon, look] = LOOKS[item.level] ?? LOOKS.info;

                return (
                    <div
                        key={item.id}
                        role={item.level === "critical" ? "alert" : "status"}
                        className={cn(
                            "flex items-start gap-3 rounded-lg border p-3 text-sm",
                            look,
                        )}
                    >
                        <Icon
                            className="mt-0.5 size-5 shrink-0"
                            aria-hidden="true"
                        />
                        <div className="min-w-0 flex-1">
                            <p className="font-semibold break-words">
                                {item.title}
                            </p>
                            <p className="break-words whitespace-pre-line">
                                {item.body}
                            </p>
                            {item.link && (
                                <Link
                                    href={item.link}
                                    className="mt-1 inline-block font-medium underline"
                                >
                                    {t("Open", "খুলুন")}
                                </Link>
                            )}
                        </div>
                        <button
                            type="button"
                            onClick={() => close(item.id)}
                            aria-label={t("Close notice", "নোটিশ বন্ধ করুন")}
                            className="rounded p-1 hover:bg-black/10 dark:hover:bg-white/10"
                        >
                            <X className="size-4" aria-hidden="true" />
                        </button>
                    </div>
                );
            })}
        </div>
    );
}
