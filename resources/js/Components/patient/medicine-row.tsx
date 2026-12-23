import { ConfirmButton, fieldClass } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { today, useText } from "@/lib/bilingual";
import { send } from "@/lib/patient-api";
import { cn } from "@/lib/utils";
import { type FormEvent, useState } from "react";

export type Schedule = {
    id: number;
    scheduled_time: string;
    dose_amount: string | number;
    dose_unit: string;
    is_active: boolean;
};

export type Medicine = {
    id: number;
    medicine_name: string;
    strength: string | null;
    dosage: string | null;
    dosage_unit: string | null;
    start_date: string;
    end_date: string | null;
    remaining_quantity: number | null;
    refill_threshold: number | null;
    instructions: string | null;
    status: "active" | "paused" | "completed" | "discontinued";
    schedules: Schedule[];
};

export function runsLow(medicine: Medicine): boolean {
    return (
        medicine.remaining_quantity !== null &&
        medicine.remaining_quantity <= (medicine.refill_threshold ?? 0)
    );
}

/** One medicine with its times and stock, and everything that can be changed about it. */
export default function MedicineRow({
    medicine,
    busy,
    run,
}: {
    medicine: Medicine;
    busy: boolean;
    run: (action: () => Promise<unknown>, done?: string) => Promise<void>;
}) {
    const { t, number, clock, date } = useText();
    const [newTime, setNewTime] = useState("08:00");
    const [bought, setBought] = useState("");
    const [open, setOpen] = useState(false);
    const [details, setDetails] = useState({
        medicine_name: medicine.medicine_name,
        strength: medicine.strength ?? "",
        end_date: medicine.end_date?.slice(0, 10) ?? "",
    });
    const times = medicine.schedules
        .filter(({ is_active }) => is_active)
        .sort((a, b) => a.scheduled_time.localeCompare(b.scheduled_time));
    const paused = medicine.status === "paused";
    const unit = times[0]?.dose_unit ?? medicine.dosage_unit ?? "tablet";

    const addTime = (event: FormEvent) => {
        event.preventDefault();
        void run(() =>
            send(`medicines/${medicine.id}/times`, {
                scheduled_time: newTime,
                dose_amount: times[0]?.dose_amount ?? 1,
                dose_unit: unit,
                start_date: today(),
                end_date: medicine.end_date,
            }),
        );
    };

    const saveDetails = (event: FormEvent) => {
        event.preventDefault();
        void run(
            () =>
                send(
                    `medicines/${medicine.id}`,
                    {
                        medicine_name: details.medicine_name,
                        strength: details.strength || null,
                        end_date: details.end_date || null,
                    },
                    "put",
                ),
            t("Medicine updated.", "ওষুধ আপডেট হয়েছে।"),
        );
    };

    const refill = async (event: FormEvent) => {
        event.preventDefault();
        await run(
            () =>
                send(`medicines/${medicine.id}/refill`, {
                    quantity: Number(bought),
                }),
            t("Stock updated.", "মজুদ আপডেট হয়েছে।"),
        );
        setBought("");
    };

    return (
        <li className="rounded-lg border border-sidebar-border/70 p-3">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="font-medium break-words text-foreground">
                        {medicine.medicine_name} {medicine.strength}
                        {paused && (
                            <span className="ml-2 rounded-full bg-muted px-2 py-0.5 text-xs font-normal text-muted-foreground">
                                {t("Paused", "সাময়িক বন্ধ")}
                            </span>
                        )}
                    </p>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {times.length > 0
                            ? times
                                  .map(
                                      (dose) =>
                                          `${clock(dose.scheduled_time)} (${number(Number(dose.dose_amount))})`,
                                  )
                                  .join(", ")
                            : t(
                                  `No times set${medicine.dosage ? `. Written: ${medicine.dosage}` : ""}`,
                                  `সময় ঠিক করা নেই${medicine.dosage ? `। লেখা আছে: ${medicine.dosage}` : ""}`,
                              )}
                        {medicine.end_date &&
                            ` · ${t("until", "শেষ")} ${date(medicine.end_date)}`}
                    </p>
                    {medicine.remaining_quantity !== null && (
                        <p
                            className={cn(
                                "mt-1 text-sm",
                                runsLow(medicine)
                                    ? "font-semibold text-amber-800 dark:text-amber-300"
                                    : "text-muted-foreground",
                            )}
                        >
                            {t(
                                `${medicine.remaining_quantity} left`,
                                `${number(medicine.remaining_quantity)}টি বাকি`,
                            )}
                        </p>
                    )}
                </div>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    aria-expanded={open}
                    onClick={() => setOpen(!open)}
                >
                    {open ? t("Close", "বন্ধ করুন") : t("Change", "বদলান")}
                </Button>
            </div>

            {open && (
                <div className="mt-3 grid gap-4 border-t border-sidebar-border/70 pt-3">
                    <form
                        onSubmit={saveDetails}
                        className="grid items-end gap-2 sm:grid-cols-[2fr_1fr_1fr_auto]"
                    >
                        <label className="grid gap-1 text-sm text-foreground">
                            {t("Name", "নাম")}
                            <input
                                className={fieldClass}
                                value={details.medicine_name}
                                maxLength={255}
                                onChange={(event) =>
                                    setDetails({
                                        ...details,
                                        medicine_name: event.target.value,
                                    })
                                }
                                required
                            />
                        </label>
                        <label className="grid gap-1 text-sm text-foreground">
                            {t("Strength", "পাওয়ার")}
                            <input
                                className={fieldClass}
                                value={details.strength}
                                maxLength={100}
                                onChange={(event) =>
                                    setDetails({
                                        ...details,
                                        strength: event.target.value,
                                    })
                                }
                            />
                        </label>
                        <label className="grid gap-1 text-sm text-foreground">
                            {t("Last day", "শেষ দিন")}
                            <input
                                type="date"
                                className={fieldClass}
                                value={details.end_date}
                                min={medicine.start_date.slice(0, 10)}
                                onChange={(event) =>
                                    setDetails({
                                        ...details,
                                        end_date: event.target.value,
                                    })
                                }
                            />
                        </label>
                        <Button type="submit" variant="outline" disabled={busy}>
                            {t("Save", "সেভ করুন")}
                        </Button>
                    </form>
                    <div className="grid gap-2">
                        {times.map((dose) => (
                            <div
                                key={dose.id}
                                className="flex items-center justify-between gap-3 text-sm text-foreground"
                            >
                                <span>
                                    {clock(dose.scheduled_time)} ·{" "}
                                    {number(Number(dose.dose_amount))}{" "}
                                    {dose.dose_unit}
                                </span>
                                <ConfirmButton
                                    question={t(
                                        "Remove this time?",
                                        "এই সময় বাদ দেবেন?",
                                    )}
                                    disabled={busy}
                                    onConfirm={() =>
                                        run(() =>
                                            send(
                                                `times/${dose.id}`,
                                                {},
                                                "delete",
                                            ),
                                        )
                                    }
                                >
                                    {t("Remove", "বাদ দিন")}
                                </ConfirmButton>
                            </div>
                        ))}
                        <form
                            onSubmit={addTime}
                            className="flex flex-wrap gap-2"
                        >
                            <input
                                type="time"
                                aria-label={t("New time", "নতুন সময়")}
                                className={cn(fieldClass, "w-36")}
                                value={newTime}
                                onChange={(event) =>
                                    setNewTime(event.target.value)
                                }
                                required
                            />
                            <Button
                                type="submit"
                                variant="outline"
                                disabled={busy}
                            >
                                {t("Add this time", "এই সময় যোগ করুন")}
                            </Button>
                        </form>
                    </div>
                    <form onSubmit={refill} className="flex flex-wrap gap-2">
                        <input
                            type="number"
                            min="1"
                            aria-label={t(
                                "How many did you buy?",
                                "কতগুলো কিনেছেন?",
                            )}
                            placeholder={t("Bought", "কিনেছি")}
                            className={cn(fieldClass, "w-36")}
                            value={bought}
                            onChange={(event) => setBought(event.target.value)}
                            required
                        />
                        <Button type="submit" variant="outline" disabled={busy}>
                            {t("Add to stock", "মজুদে যোগ করুন")}
                        </Button>
                    </form>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={busy}
                            onClick={() =>
                                run(() =>
                                    send(
                                        `medicines/${medicine.id}`,
                                        {
                                            status: paused
                                                ? "active"
                                                : "paused",
                                        },
                                        "put",
                                    ),
                                )
                            }
                        >
                            {paused
                                ? t("Start again", "আবার শুরু করুন")
                                : t("Pause", "সাময়িক বন্ধ")}
                        </Button>
                        <ConfirmButton
                            question={t(
                                "Stop this medicine?",
                                "এই ওষুধ বন্ধ করবেন?",
                            )}
                            disabled={busy}
                            onConfirm={() =>
                                run(
                                    () =>
                                        send(
                                            `medicines/${medicine.id}`,
                                            {},
                                            "delete",
                                        ),
                                    t(
                                        "Stopped. Its history stays in your report.",
                                        "বন্ধ হয়েছে। এর ইতিহাস রিপোর্টে থাকবে।",
                                    ),
                                )
                            }
                        >
                            {t("Stop medicine", "ওষুধ বন্ধ করুন")}
                        </ConfirmButton>
                    </div>
                </div>
            )}
        </li>
    );
}
