import { type AppPageProps } from "@/types";
import { usePage } from "@inertiajs/react";

const TIME_ZONE = "Asia/Dhaka";

export type Text = ReturnType<typeof useText>;

/** Text, dates and numbers in the language the visitor chose. */
export function useText() {
    const { locale } = usePage<AppPageProps>().props;
    const isBangla = locale === "bn";
    const region = isBangla ? "bn-BD" : "en-GB";
    const format = (value: string, options: Intl.DateTimeFormatOptions) =>
        new Intl.DateTimeFormat(region, {
            // A plain date has no time zone of its own.
            timeZone: value.length === 10 ? "UTC" : TIME_ZONE,
            ...options,
        }).format(new Date(value));

    return {
        isBangla,
        t: (english: string, bangla: string) => (isBangla ? bangla : english),
        date: (value: string) =>
            format(value, { day: "numeric", month: "short", year: "numeric" }),
        time: (value: string) =>
            format(value, { hour: "numeric", minute: "2-digit", hour12: true }),
        dateTime: (value: string) =>
            format(value, {
                day: "numeric",
                month: "short",
                hour: "numeric",
                minute: "2-digit",
                hour12: true,
            }),
        month: (year: number, month: number) =>
            new Intl.DateTimeFormat(region, {
                timeZone: "UTC",
                month: "long",
                year: "numeric",
            }).format(new Date(Date.UTC(year, month - 1, 1))),
        /** "20:00:00" as "8:00 pm" */
        clock: (value: string) =>
            new Intl.DateTimeFormat(region, {
                timeZone: "UTC",
                hour: "numeric",
                minute: "2-digit",
                hour12: true,
            }).format(new Date(`2000-01-01T${value.slice(0, 5)}:00Z`)),
        number: (value: number) =>
            new Intl.NumberFormat(region, { maximumFractionDigits: 2 }).format(
                value,
            ),
    };
}

/** Today in Bangladesh as YYYY-MM-DD. */
export function today(): string {
    return new Intl.DateTimeFormat("en-CA", { timeZone: TIME_ZONE }).format(
        new Date(),
    );
}
