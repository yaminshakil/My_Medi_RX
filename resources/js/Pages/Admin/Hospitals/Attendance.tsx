import {
    Empty,
    Field,
    type Message,
    Notice,
    PageIntro,
    Panel,
    fieldClass,
} from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { findPlace } from "@/lib/location";
import { Head, router, useForm } from "@inertiajs/react";
import { LocateFixed, MapPinCheck } from "lucide-react";
import { type FormEvent, useState } from "react";

type Props = {
    date: string;
    hospital: {
        id: number;
        name: string;
        latitude: string | number | null;
        longitude: string | number | null;
        radius: number;
    } | null;
    visits: {
        id: number;
        doctor: string | null;
        checked_in_at: string;
        check_in_distance: number;
        checked_out_at: string | null;
        check_out_distance: number | null;
    }[];
};

export default function Attendance({ date, hospital, visits }: Props) {
    const { t, number, time } = useText();
    const [message, setMessage] = useState<Message>(null);
    const [locating, setLocating] = useState(false);
    const { data, setData, put, processing, errors } = useForm({
        hospital_id: hospital?.id ?? 0,
        latitude: String(hospital?.latitude ?? ""),
        longitude: String(hospital?.longitude ?? ""),
        radius: String(hospital?.radius ?? 200),
    });

    const title = t("Doctor attendance", "ডাক্তারের উপস্থিতি");
    const page = "/admin/doctor-attendance";

    const useThisPlace = async () => {
        setLocating(true);
        setMessage(null);

        try {
            const place = await findPlace();
            setData((current) => ({
                ...current,
                latitude: place.latitude.toFixed(7),
                longitude: place.longitude.toFixed(7),
            }));
            setMessage({
                kind: "good",
                text: t(
                    `Location found, exact to about ${Math.ceil(place.accuracy)} m. Press Save to keep it.`,
                    `অবস্থান পাওয়া গেছে, প্রায় ${number(Math.ceil(place.accuracy))} মিটার পর্যন্ত সঠিক। রাখতে "সংরক্ষণ" চাপুন।`,
                ),
            });
        } catch {
            setMessage({
                kind: "bad",
                text: t(
                    "The location could not be read. Allow it in your browser and try again.",
                    "অবস্থান জানা যায়নি। ব্রাউজারে অনুমতি দিয়ে আবার চেষ্টা করুন।",
                ),
            });
        } finally {
            setLocating(false);
        }
    };

    const save = (event: FormEvent) => {
        event.preventDefault();
        setMessage(null);
        put(page, {
            preserveScroll: true,
            onSuccess: () =>
                setMessage({
                    kind: "good",
                    text: t(
                        "Attendance area saved.",
                        "উপস্থিতির এলাকা সংরক্ষণ হয়েছে।",
                    ),
                }),
            onError: () =>
                setMessage({
                    kind: "bad",
                    text: t(
                        "Not saved. Check the numbers below.",
                        "সংরক্ষণ হয়নি। নিচের সংখ্যাগুলো দেখুন।",
                    ),
                }),
        });
    };

    return (
        <AppLayout breadcrumbs={[{ title, href: page }]}>
            <Head title={title} />
            <div className="flex max-w-5xl flex-1 flex-col gap-6 p-4 md:p-6">
                <PageIntro icon={MapPinCheck} title={title}>
                    {hospital?.name ??
                        t(
                            "Add a hospital first.",
                            "আগে একটি হাসপাতাল যোগ করুন।",
                        )}
                </PageIntro>
                <Notice message={message} />
                {hospital && (
                    <>
                        <Panel
                            title={t("Who came", "কারা এসেছেন")}
                            action={
                                <input
                                    type="date"
                                    aria-label={t("Date", "তারিখ")}
                                    className={`${fieldClass} w-auto`}
                                    value={date}
                                    onChange={(event) =>
                                        event.target.value &&
                                        router.get(
                                            page,
                                            {
                                                date: event.target.value,
                                                hospital_id: hospital.id,
                                            },
                                            { preserveState: true },
                                        )
                                    }
                                />
                            }
                        >
                            {visits.length === 0 ? (
                                <Empty>
                                    {t(
                                        "Nobody checked in on this day.",
                                        "এই দিনে কেউ চেক-ইন করেননি।",
                                    )}
                                </Empty>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-md text-left text-sm">
                                        <thead className="border-b text-muted-foreground">
                                            <tr>
                                                <th className="py-2 pr-4 font-medium">
                                                    {t("Doctor", "ডাক্তার")}
                                                </th>
                                                <th className="py-2 pr-4 font-medium">
                                                    {t("In", "এসেছেন")}
                                                </th>
                                                <th className="py-2 font-medium">
                                                    {t("Out", "গেছেন")}
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-border">
                                            {visits.map((visit) => (
                                                <tr key={visit.id}>
                                                    <td className="py-3 pr-4 font-medium">
                                                        {visit.doctor}
                                                    </td>
                                                    <td className="py-3 pr-4">
                                                        {time(
                                                            visit.checked_in_at,
                                                        )}
                                                        <span className="text-muted-foreground">
                                                            {" "}
                                                            ·{" "}
                                                            {number(
                                                                visit.check_in_distance,
                                                            )}{" "}
                                                            {t("m", "মি")}
                                                        </span>
                                                    </td>
                                                    <td className="py-3">
                                                        {visit.checked_out_at
                                                            ? time(
                                                                  visit.checked_out_at,
                                                              )
                                                            : "—"}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </Panel>

                        <Panel
                            title={t(
                                "Where attendance counts",
                                "কোথায় উপস্থিতি গণ্য হবে",
                            )}
                            hint={t(
                                "Stand at the middle of the hospital and press the button, or type the map numbers.",
                                "হাসপাতালের মাঝখানে দাঁড়িয়ে বোতামটি চাপুন, অথবা ম্যাপের সংখ্যা লিখুন।",
                            )}
                        >
                            <form
                                onSubmit={save}
                                className="grid gap-4 sm:grid-cols-3"
                            >
                                <Field
                                    label={t("Latitude", "অক্ষাংশ")}
                                    hint={errors.latitude}
                                >
                                    <input
                                        inputMode="decimal"
                                        required
                                        className={fieldClass}
                                        value={data.latitude}
                                        onChange={(event) =>
                                            setData(
                                                "latitude",
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field
                                    label={t("Longitude", "দ্রাঘিমাংশ")}
                                    hint={errors.longitude}
                                >
                                    <input
                                        inputMode="decimal"
                                        required
                                        className={fieldClass}
                                        value={data.longitude}
                                        onChange={(event) =>
                                            setData(
                                                "longitude",
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field
                                    label={t(
                                        "Distance allowed (m)",
                                        "অনুমোদিত দূরত্ব (মিটার)",
                                    )}
                                    hint={
                                        errors.radius ??
                                        t("50 to 1000", "৫০ থেকে ১০০০")
                                    }
                                >
                                    <input
                                        type="number"
                                        min={50}
                                        max={1000}
                                        required
                                        className={fieldClass}
                                        value={data.radius}
                                        onChange={(event) =>
                                            setData(
                                                "radius",
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <div className="flex flex-wrap gap-2 sm:col-span-3">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={locating}
                                        onClick={useThisPlace}
                                    >
                                        <LocateFixed
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        {locating
                                            ? t(
                                                  "Finding your location…",
                                                  "অবস্থান খোঁজা হচ্ছে…",
                                              )
                                            : t(
                                                  "Use my location now",
                                                  "আমার এখনকার অবস্থান নিন",
                                              )}
                                    </Button>
                                    <Button type="submit" disabled={processing}>
                                        {t("Save", "সংরক্ষণ")}
                                    </Button>
                                </div>
                            </form>
                        </Panel>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
