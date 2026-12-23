import { Empty, Loading, Panel } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { today, useText } from "@/lib/bilingual";
import { patientData } from "@/lib/patient-api";
import { type AxiosRequestConfig } from "axios";
import { cn } from "@/lib/utils";
import { ChevronLeft, ChevronRight, Flame } from "lucide-react";
import { useEffect, useState } from "react";

type Day = {
    day: number;
    date: string;
    consistency: number | null;
    status: string;
};

type DayDose = {
    name: string;
    dosage: string;
    time: string;
    status: "Taken" | "Missed" | "Skipped" | "Upcoming" | "Pending";
};

const WEEKDAYS: [string, string][] = [
    ["Sun", "রবি"],
    ["Mon", "সোম"],
    ["Tue", "মঙ্গল"],
    ["Wed", "বুধ"],
    ["Thu", "বৃহঃ"],
    ["Fri", "শুক্র"],
    ["Sat", "শনি"],
];

const LEVELS = [
    {
        from: 1,
        color: "bg-emerald-700 text-white",
        english: "All taken",
        bangla: "সব নেওয়া",
    },
    {
        from: 0.5,
        color: "bg-emerald-300 text-emerald-950",
        english: "Most taken",
        bangla: "বেশিরভাগ",
    },
    {
        from: 0.01,
        color: "bg-amber-300 text-amber-950",
        english: "Some taken",
        bangla: "কিছু",
    },
    {
        from: 0,
        color: "bg-rose-600 text-white",
        english: "None taken",
        bangla: "একটিও না",
    },
];

const SKIPPED = {
    color: "bg-slate-400 text-slate-950",
    english: "Skipped on purpose",
    bangla: "ইচ্ছা করে নেওয়া হয়নি",
};

/** A month of colored days, the current streak, and the doses of a chosen day. */
export default function AdherenceCalendar({
    version,
    read = patientData,
    title,
}: {
    version: number;
    title?: string;
    /** Where the numbers come from; the signed-in patient's own unless given. Must not change between renders. */
    read?: <T>(path: string, config?: AxiosRequestConfig) => Promise<T>;
}) {
    const { t, number, month, date } = useText();
    const [now] = useState(today);
    const [shown, setShown] = useState({
        year: Number(now.slice(0, 4)),
        month: Number(now.slice(5, 7)),
    });
    const [days, setDays] = useState<Day[] | null>(null);
    const [streak, setStreak] = useState({ current: 0, longest: 0 });
    const [percentage, setPercentage] = useState<number | null>(null);
    const [chosen, setChosen] = useState<string | null>(null);
    const [doses, setDoses] = useState<DayDose[] | null>(null);

    useEffect(() => {
        let current = true;

        read<{ data: { heatmap: Day[] } }>("adherence/month", {
            params: shown,
        })
            .then(({ data }) => current && setDays(data.heatmap))
            .catch(() => current && setDays([]));

        return () => {
            current = false;
        };
    }, [shown, version, read]);

    useEffect(() => {
        read<{
            current_streak_days: number;
            longest_streak_days: number;
        }>("adherence/streaks")
            .then((data) =>
                setStreak({
                    current: data.current_streak_days,
                    longest: data.longest_streak_days,
                }),
            )
            .catch(() => undefined);
        read<{ adherence_percentage: number | null }>("adherence")
            .then((data) => setPercentage(data.adherence_percentage))
            .catch(() => undefined);
    }, [version, read]);

    useEffect(() => {
        if (!chosen) {
            return;
        }

        let current = true;
        read<{ data: { items: DayDose[] } }>("adherence/day", {
            params: { date: chosen },
        })
            .then(({ data }) => current && setDoses(data.items))
            .catch(() => current && setDoses([]));

        return () => {
            current = false;
        };
    }, [chosen, version, read]);

    const change = (step: number) => {
        const next = new Date(Date.UTC(shown.year, shown.month - 1 + step, 1));

        setDays(null);
        setChosen(null);
        setShown({
            year: next.getUTCFullYear(),
            month: next.getUTCMonth() + 1,
        });
    };

    const isThisMonth =
        shown.year === Number(now.slice(0, 4)) &&
        shown.month === Number(now.slice(5, 7));
    const firstWeekday = new Date(
        Date.UTC(shown.year, shown.month - 1, 1),
    ).getUTCDay();
    const statusName: Record<DayDose["status"], string> = {
        Taken: t("Taken", "নেওয়া হয়েছে"),
        Missed: t("Missed", "বাদ পড়েছে"),
        Skipped: t("Skipped", "নেওয়া হয়নি"),
        Upcoming: t("Upcoming", "সামনে আছে"),
        Pending: t("Waiting", "অপেক্ষায়"),
    };

    return (
        <Panel
            title={title ?? t("Your consistency", "আপনার নিয়মিততা")}
            hint={
                percentage === null
                    ? t(
                          "Colors appear once you mark doses.",
                          "ডোজ চিহ্নিত করলে রং দেখা যাবে।",
                      )
                    : t(
                          `${number(percentage)}% of doses taken in the last 30 days`,
                          `গত ৩০ দিনে ${number(percentage)}% ডোজ নেওয়া হয়েছে`,
                      )
            }
        >
            <div className="mb-4 flex items-center gap-3 rounded-lg bg-muted/50 p-3">
                <Flame
                    className="size-6 shrink-0 text-orange-600 dark:text-orange-400"
                    aria-hidden="true"
                />
                <p className="text-sm text-foreground">
                    <strong className="text-lg">
                        {number(streak.current)}
                    </strong>{" "}
                    {t("days in a row", "দিন টানা")}
                    <span className="text-muted-foreground">
                        {" "}
                        · {t("best", "সেরা")} {number(streak.longest)}
                    </span>
                </p>
            </div>

            <div className="mb-3 flex items-center justify-between">
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label={t("Previous month", "আগের মাস")}
                    onClick={() => change(-1)}
                >
                    <ChevronLeft className="size-4" aria-hidden="true" />
                </Button>
                <p className="font-medium text-foreground">
                    {month(shown.year, shown.month)}
                </p>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label={t("Next month", "পরের মাস")}
                    disabled={isThisMonth}
                    onClick={() => change(1)}
                >
                    <ChevronRight className="size-4" aria-hidden="true" />
                </Button>
            </div>

            {days === null ? (
                <Loading />
            ) : (
                <div className="grid grid-cols-7 gap-1.5 text-center">
                    {WEEKDAYS.map(([english, bangla]) => (
                        <span
                            key={english}
                            className="text-xs text-muted-foreground"
                        >
                            {t(english, bangla)}
                        </span>
                    ))}
                    {days.map((day, index) => {
                        const level =
                            day.status === "skipped"
                                ? SKIPPED
                                : LEVELS.find(
                                      ({ from }) =>
                                          (day.consistency ?? -1) >= from,
                                  );

                        return (
                            <button
                                key={day.date}
                                type="button"
                                onClick={() => {
                                    setDoses(null);
                                    setChosen(
                                        chosen === day.date ? null : day.date,
                                    );
                                }}
                                aria-pressed={chosen === day.date}
                                aria-label={`${date(day.date)}: ${level ? t(level.english, level.bangla) : t("no doses", "ডোজ নেই")}`}
                                style={
                                    index === 0
                                        ? { gridColumnStart: firstWeekday + 1 }
                                        : undefined
                                }
                                className={cn(
                                    "flex aspect-square items-center justify-center rounded-md text-sm font-medium",
                                    level?.color ??
                                        "bg-muted text-muted-foreground",
                                    day.date === now && "ring-2 ring-primary",
                                    chosen === day.date &&
                                        "ring-2 ring-foreground",
                                )}
                            >
                                {number(day.day)}
                            </button>
                        );
                    })}
                </div>
            )}

            <ul className="mt-4 flex flex-wrap gap-x-4 gap-y-2 text-xs text-muted-foreground">
                {[...LEVELS, SKIPPED].map((level) => (
                    <li
                        key={level.english}
                        className="flex items-center gap-1.5"
                    >
                        <span
                            className={cn("size-3 rounded-sm", level.color)}
                            aria-hidden="true"
                        />
                        {t(level.english, level.bangla)}
                    </li>
                ))}
            </ul>

            {chosen && (
                <div className="mt-4 border-t border-sidebar-border/70 pt-4">
                    <h3 className="mb-2 text-sm font-semibold text-foreground">
                        {date(chosen)}
                    </h3>
                    {doses === null ? (
                        <Loading />
                    ) : doses.length === 0 ? (
                        <Empty>
                            {t(
                                "No doses on this day.",
                                "এই দিনে কোনো ডোজ নেই।",
                            )}
                        </Empty>
                    ) : (
                        <ul className="grid gap-2 text-sm">
                            {doses.map((dose, index) => (
                                <li
                                    key={index}
                                    className="flex justify-between gap-3"
                                >
                                    <span className="text-foreground">
                                        {dose.time} · {dose.name} {dose.dosage}
                                    </span>
                                    <span className="shrink-0 text-muted-foreground">
                                        {statusName[dose.status]}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            )}
        </Panel>
    );
}
