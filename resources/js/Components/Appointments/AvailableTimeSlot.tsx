import { Button } from "@/Components/ui/button";
import { cn } from "@/lib/utils";
import dayjs from "dayjs";
import { CalendarX2, Clock, LoaderCircle } from "lucide-react";
import { useEffect, useState } from "react";
import { useText } from "@/lib/bilingual";
import { useWord } from "@/lib/words";

type SlotStatus = "available" | "booked" | "leave" | "off_duty" | "past";

type Slot = {
    time: string;
    label: string;
    status: SlotStatus;
    reason: string | null;
};

type SlotDay = {
    closed: string | null;
    hours: string | null;
    slots: Slot[];
};

const statusLabels: Record<Exclude<SlotStatus, "available">, string> = {
    booked: "Booked",
    leave: "On leave",
    off_duty: "Off duty",
    past: "Passed",
};

/**
 * The bookable times of the chosen chamber and date. The server works them out
 * with the same rules that check a booking (roster, leave, existing
 * appointments), so only times it will accept can be picked.
 */
export default function AvailableTimeSlot({
    data,
    setData,
    selectedChamber,
    ignoreAppointmentId = null,
}: {
    data: { appointment_date: string; appointment_time: string };
    setData: (key: "appointment_time", value: string) => void;
    selectedChamber: { id: number };
    ignoreAppointmentId?: number | null;
}) {
    const { t } = useText();
    const word = useWord();
    const date = data.appointment_date
        ? dayjs(data.appointment_date).format("YYYY-MM-DD")
        : "";
    const [day, setDay] = useState<SlotDay | null>(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        if (!date) {
            return;
        }

        const controller = new AbortController();
        setDay(null);
        setFailed(false);

        fetch(
            route("appointments.slots", {
                chamber_id: selectedChamber.id,
                date,
                ...(ignoreAppointmentId ? { ignore: ignoreAppointmentId } : {}),
            }),
            {
                headers: { Accept: "application/json" },
                credentials: "same-origin",
                signal: controller.signal,
            },
        )
            .then((response) => {
                if (!response.ok) {
                    throw new Error(String(response.status));
                }

                return response.json() as Promise<SlotDay>;
            })
            .then(setDay)
            .catch((error: unknown) => {
                if ((error as Error).name !== "AbortError") {
                    setFailed(true);
                }
            });

        return () => controller.abort();
    }, [selectedChamber.id, date, ignoreAppointmentId]);

    // Drop a chosen time the newly loaded day no longer offers.
    useEffect(() => {
        if (
            day &&
            data.appointment_time &&
            !day.slots.some(
                (slot) =>
                    slot.status === "available" &&
                    slot.time === data.appointment_time,
            )
        ) {
            setData("appointment_time", "");
        }
        // Only re-check when a new day loads.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [day]);

    const available = day?.slots.filter((slot) => slot.status === "available");

    return (
        <div className="mb-6 rounded-xl bg-white p-4 shadow dark:bg-neutral-900">
            <h3 className="mb-1 text-lg font-semibold text-foreground">
                {t("Available slots on", "খালি সময়:")}{" "}
                {dayjs(date).format("DD MMM, YYYY")}
            </h3>
            {day?.hours && (
                <p className="mb-3 text-sm text-muted-foreground">
                    {t("Doctor's hours:", "ডাক্তারের সময়:")} {day.hours}
                    {available && ` · ${available.length} ${t("free", "খালি")}`}
                </p>
            )}

            {failed && (
                <p className="text-sm text-red-700 dark:text-red-300">
                    {t(
                        "Could not load the slots. Please pick the date again.",
                        "সময়গুলো আনা যায়নি। তারিখটি আবার বেছে নিন।",
                    )}
                </p>
            )}

            {!day && !failed && (
                <p className="flex items-center gap-2 text-sm text-muted-foreground">
                    <LoaderCircle className="size-4 animate-spin" />
                    {t(
                        "Checking the doctor's schedule…",
                        "ডাক্তারের সময়সূচি দেখা হচ্ছে…",
                    )}
                </p>
            )}

            {day?.closed && (
                <p className="flex items-start gap-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-950/60 dark:text-amber-100">
                    <CalendarX2 className="mt-0.5 size-4 shrink-0" />
                    {day.closed}
                </p>
            )}

            {day && !day.closed && available?.length === 0 && (
                <p className="mb-3 text-sm text-muted-foreground">
                    {t(
                        "Every slot on this day is taken or unavailable. Please choose another day.",
                        "এই দিনে কোনো সময় খালি নেই। অন্য দিন বেছে নিন।",
                    )}
                </p>
            )}

            {day && day.slots.length > 0 && (
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-3">
                    {day.slots.map((slot) => {
                        const isSelected = data.appointment_time === slot.time;
                        const disabled = slot.status !== "available";

                        return (
                            <Button
                                key={slot.time}
                                type="button"
                                disabled={disabled}
                                title={slot.reason ?? undefined}
                                aria-pressed={isSelected}
                                onClick={() =>
                                    setData("appointment_time", slot.time)
                                }
                                className={cn(
                                    "flex h-auto flex-col items-center justify-center rounded-lg border px-4 py-2 text-sm",
                                    disabled
                                        ? "cursor-not-allowed bg-gray-200 text-gray-500 dark:bg-neutral-800 dark:text-neutral-400"
                                        : isSelected
                                          ? "text-white"
                                          : "bg-gray-100 text-black hover:bg-blue-100 dark:bg-neutral-800 dark:text-neutral-100 dark:hover:bg-neutral-700",
                                )}
                            >
                                <span className="flex items-center gap-2">
                                    <Clock
                                        className={cn(
                                            "size-4",
                                            isSelected
                                                ? "text-white"
                                                : "text-[var(--base-color)]",
                                        )}
                                    />
                                    {slot.label}
                                </span>
                                {disabled && (
                                    <span className="text-[11px] leading-tight">
                                        {word(
                                            statusLabels[
                                                slot.status as Exclude<
                                                    SlotStatus,
                                                    "available"
                                                >
                                            ],
                                        )}
                                    </span>
                                )}
                            </Button>
                        );
                    })}
                </div>
            )}
        </div>
    );
}
