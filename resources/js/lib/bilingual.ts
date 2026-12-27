import { type AppPageProps } from "@/types";
import { usePage } from "@inertiajs/react";

const TIME_ZONE = "Asia/Dhaka";

export type Text = ReturnType<typeof useText>;

/** Bangla puts the part of the day first: "রাত ৮:৩০" and not "৮:৩০ PM". */
function banglaTime(options: Intl.DateTimeFormatOptions, value: Date): string {
    const parts = new Intl.DateTimeFormat("bn-BD", {
        ...options,
        ...(options.hour12 && { dayPeriod: "short" }),
    }).formatToParts(value);
    const period = parts.findIndex((part) => part.type === "dayPeriod");

    if (period > 0) {
        const name = parts[period].value.replace("রাত্রি", "রাত");
        // The space before it goes too.
        parts.splice(period - 1, 2);
        const hour = parts.findIndex((part) => part.type === "hour");
        parts.splice(hour, 0, { type: "dayPeriod", value: `${name} ` });
    }

    return parts.map((part) => part.value).join("");
}

/** Text, dates and numbers in the language the visitor chose. */
export function useText() {
    const { locale } = usePage<AppPageProps>().props;
    const isBangla = locale === "bn";
    const region = isBangla ? "bn-BD" : "en-GB";
    const write = (value: Date, options: Intl.DateTimeFormatOptions) =>
        isBangla
            ? banglaTime(options, value)
            : new Intl.DateTimeFormat(region, options).format(value);
    const format = (value: string, options: Intl.DateTimeFormatOptions) =>
        write(new Date(value), {
            // A plain date has no time zone of its own.
            timeZone: value.length === 10 ? "UTC" : TIME_ZONE,
            ...options,
        });

    return {
        isBangla,
        region,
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
            write(new Date(`2000-01-01T${value.slice(0, 5)}:00Z`), {
                timeZone: "UTC",
                hour: "numeric",
                minute: "2-digit",
                hour12: true,
            }),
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
