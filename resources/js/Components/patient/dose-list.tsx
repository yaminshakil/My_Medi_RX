import {
    type Medicine,
    type Schedule,
} from "@/Components/patient/medicine-row";
import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { send } from "@/lib/patient-api";
import { cn } from "@/lib/utils";
import { Check, Clock, X } from "lucide-react";

export type Dose = {
    id: number;
    scheduled_at: string;
    snoozed_until: string | null;
    status: "upcoming" | "taken" | "missed" | "skipped" | "snoozed";
    medication: Medicine | null;
    schedule: Schedule | null;
};

const SNOOZE_MINUTES = 15;

/** Snoozing only makes sense once the reminder is about to come or has come. */
function isDue({ status, scheduled_at }: Dose): boolean {
    return (
        status === "snoozed" ||
        Date.parse(scheduled_at) <= Date.now() + SNOOZE_MINUTES * 60_000
    );
}

const STATUS_STYLE: Record<Dose["status"], string> = {
    upcoming: "bg-blue-100 text-blue-900 dark:bg-blue-950 dark:text-blue-100",
    snoozed:
        "bg-violet-100 text-violet-900 dark:bg-violet-950 dark:text-violet-100",
    taken: "bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-100",
    missed: "bg-rose-100 text-rose-900 dark:bg-rose-950 dark:text-rose-100",
    skipped: "bg-muted text-muted-foreground",
};

/** Today's doses with their live status and answer buttons. */
export default function DoseList({
    doses,
    busy,
    run,
}: {
    doses: Dose[];
    busy: boolean;
    run: (action: () => Promise<unknown>) => Promise<void>;
}) {
    const { t, number, time } = useText();
    const statusName: Record<Dose["status"], string> = {
        upcoming: t("Upcoming", "সামনে আছে"),
        snoozed: t("Snoozed", "পরে মনে করাবে"),
        taken: t("Taken", "নেওয়া হয়েছে"),
        missed: t("Missed", "বাদ পড়েছে"),
        skipped: t("Skipped", "নেওয়া হয়নি"),
    };

    return (
        <ul className="grid gap-3">
            {doses.map((dose) => (
                <li
                    key={dose.id}
                    className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-sidebar-border/70 p-3"
                >
                    <div className="min-w-0">
                        <p className="font-medium break-words text-foreground">
                            {dose.medication?.medicine_name}{" "}
                            {dose.medication?.strength}
                        </p>
                        <p className="mt-0.5 text-sm text-muted-foreground">
                            {time(dose.scheduled_at)}
                            {dose.schedule &&
                                ` · ${number(Number(dose.schedule.dose_amount))} ${dose.schedule.dose_unit}`}
                            {dose.medication?.instructions &&
                                ` · ${dose.medication.instructions}`}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <span
                            className={cn(
                                "rounded-full px-2.5 py-1 text-xs font-medium",
                                STATUS_STYLE[dose.status],
                            )}
                        >
                            {statusName[dose.status]}
                            {dose.status === "snoozed" &&
                                dose.snoozed_until &&
                                ` · ${time(dose.snoozed_until)}`}
                        </span>
                        {["upcoming", "snoozed"].includes(dose.status) && (
                            <>
                                <Button
                                    type="button"
                                    size="sm"
                                    disabled={busy}
                                    onClick={() =>
                                        run(() =>
                                            send(`doses/${dose.id}/taken`),
                                        )
                                    }
                                >
                                    <Check
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {t("I took it", "নিয়েছি")}
                                </Button>
                                {isDue(dose) && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        disabled={busy}
                                        onClick={() =>
                                            run(() =>
                                                send(
                                                    `doses/${dose.id}/snooze`,
                                                    {
                                                        minutes: SNOOZE_MINUTES,
                                                    },
                                                ),
                                            )
                                        }
                                    >
                                        <Clock
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        {t("In 15 min", "১৫ মিনিট পরে")}
                                    </Button>
                                )}
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    disabled={busy}
                                    onClick={() =>
                                        run(() => send(`doses/${dose.id}/skip`))
                                    }
                                >
                                    <X className="size-4" aria-hidden="true" />
                                    {t("Skip", "বাদ দিন")}
                                </Button>
                            </>
                        )}
                    </div>
                </li>
            ))}
        </ul>
    );
}
