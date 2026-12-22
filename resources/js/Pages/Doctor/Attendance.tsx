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
import { type Place, findPlace } from "@/lib/location";
import { confirmWithDevice, wasCancelled } from "@/lib/passkey";
import { problem } from "@/lib/patient-api";
import { Head, Link, router } from "@inertiajs/react";
import axios from "axios";
import { Fingerprint, LogOut, MapPinCheck } from "lucide-react";
import { useState } from "react";

type Hospital = {
    id: number;
    name: string;
    address: string | null;
    radius: number;
    hasLocation: boolean;
};

type Visit = {
    id: number;
    hospital: string | null;
    checked_in_at: string;
    checked_out_at: string | null;
};

type Props = {
    hasDevice: boolean;
    openId: number | null;
    hospitals: Hospital[];
    visits: Visit[];
};

type Step = "location" | "device" | null;

export default function Attendance({
    hasDevice,
    openId,
    hospitals,
    visits,
}: Props) {
    const text = useText();
    const { t, number, dateTime, time } = text;
    const [hospitalId, setHospitalId] = useState(hospitals[0]?.id ?? 0);
    const [step, setStep] = useState<Step>(null);
    const [message, setMessage] = useState<Message>(null);
    const chosen = hospitals.find(({ id }) => id === Number(hospitalId));
    const openVisit = visits.find(({ id }) => id === openId);

    const record = async (leaving: boolean) => {
        setMessage(null);
        setStep("location");
        let place: Place;

        try {
            place = await findPlace();
        } catch {
            setStep(null);
            setMessage({
                kind: "bad",
                text: t(
                    "Your location could not be read. Turn on location, allow it for this site, and try again.",
                    "আপনার অবস্থান জানা যায়নি। লোকেশন চালু করুন, এই সাইটকে অনুমতি দিন, তারপর আবার চেষ্টা করুন।",
                ),
            });

            return;
        }

        setStep("device");

        try {
            const proof = { ...place, device: await confirmWithDevice() };
            await (leaving
                ? axios.put("/doctor/attendance", proof)
                : axios.post("/doctor/attendance", {
                      ...proof,
                      hospital_id: hospitalId,
                  }));
            router.reload();
            setMessage({
                kind: "good",
                text: leaving
                    ? t("Checked out.", "চেক-আউট হয়েছে।")
                    : t("Checked in.", "চেক-ইন হয়েছে।"),
            });
        } catch (error) {
            setMessage({
                kind: "bad",
                text: wasCancelled(error)
                    ? t(
                          "Cancelled. Nothing was recorded.",
                          "বাতিল হয়েছে। কিছু রেকর্ড হয়নি।",
                      )
                    : problem(
                          error,
                          text,
                          t(
                              "Not recorded. Check that you are inside the hospital with GPS on, and try again.",
                              "রেকর্ড হয়নি। হাসপাতালের ভেতরে আছেন কি না ও জিপিএস চালু কি না দেখে আবার চেষ্টা করুন।",
                          ),
                      ),
            });
        } finally {
            setStep(null);
        }
    };

    const working =
        step === "location"
            ? t("Finding your location…", "আপনার অবস্থান খোঁজা হচ্ছে…")
            : t("Waiting for your fingerprint…", "আঙুলের ছাপের অপেক্ষায়…");
    const title = t("Attendance", "উপস্থিতি");

    return (
        <AppLayout breadcrumbs={[{ title, href: "/doctor/attendance" }]}>
            <Head title={title} />
            <div className="flex max-w-4xl flex-1 flex-col gap-6 p-4 md:p-6">
                <PageIntro icon={MapPinCheck} title={title}>
                    {t(
                        "Check in and out while you are inside the hospital. Your phone confirms the place, and your fingerprint or face confirms it is you.",
                        "হাসপাতালের ভেতরে থাকা অবস্থায় চেক-ইন ও চেক-আউট করুন। ফোন জায়গাটি নিশ্চিত করে, আর আঙুলের ছাপ বা মুখ নিশ্চিত করে যে এটি আপনিই।",
                    )}
                </PageIntro>
                <Notice message={message} />

                {!hasDevice ? (
                    <Panel
                        title={t(
                            "First, add this device",
                            "আগে এই ডিভাইস যোগ করুন",
                        )}
                        hint={t(
                            "Attendance needs the fingerprint or face check of your own phone.",
                            "উপস্থিতির জন্য আপনার নিজের ফোনের আঙুলের ছাপ বা মুখ যাচাই লাগবে।",
                        )}
                    >
                        <Button asChild>
                            <Link href={route("devices.index")}>
                                <Fingerprint
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                {t("Add device", "ডিভাইস যোগ করুন")}
                            </Link>
                        </Button>
                    </Panel>
                ) : openVisit ? (
                    <Panel
                        title={t(
                            `You are at ${openVisit.hospital ?? "the hospital"}`,
                            `আপনি ${openVisit.hospital ?? "হাসপাতালে"} আছেন`,
                        )}
                        hint={`${t("Checked in", "চেক-ইন")}: ${dateTime(openVisit.checked_in_at)}`}
                    >
                        <Button
                            type="button"
                            disabled={step !== null}
                            onClick={() => record(true)}
                        >
                            <LogOut className="size-4" aria-hidden="true" />
                            {step ? working : t("Check out", "চেক-আউট করুন")}
                        </Button>
                    </Panel>
                ) : hospitals.length === 0 ? (
                    <Empty>
                        {t(
                            "You are not listed at any hospital yet. A hospital can add you to a department or a duty, or you can add a chamber there.",
                            "আপনি এখনো কোনো হাসপাতালের তালিকায় নেই। হাসপাতাল আপনাকে বিভাগ বা ডিউটিতে যোগ করতে পারে, অথবা আপনি সেখানে চেম্বার যোগ করতে পারেন।",
                        )}
                    </Empty>
                ) : (
                    <Panel title={t("Check in", "চেক-ইন")}>
                        <Field
                            label={t("Hospital", "হাসপাতাল")}
                            hint={
                                chosen?.hasLocation
                                    ? t(
                                          `Works within ${chosen.radius} m of the hospital.`,
                                          `হাসপাতালের ${number(chosen.radius)} মিটারের মধ্যে কাজ করবে।`,
                                      )
                                    : t(
                                          "This hospital has not set its location yet, so check-in is not possible there.",
                                          "এই হাসপাতাল এখনো নিজের অবস্থান দেয়নি, তাই সেখানে চেক-ইন করা যাবে না।",
                                      )
                            }
                            className="max-w-md"
                        >
                            <select
                                className={fieldClass}
                                value={hospitalId}
                                onChange={(event) =>
                                    setHospitalId(Number(event.target.value))
                                }
                            >
                                {hospitals.map((hospital) => (
                                    <option
                                        key={hospital.id}
                                        value={hospital.id}
                                    >
                                        {hospital.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Button
                            type="button"
                            className="mt-4"
                            disabled={step !== null || !chosen?.hasLocation}
                            onClick={() => record(false)}
                        >
                            <Fingerprint
                                className="size-4"
                                aria-hidden="true"
                            />
                            {step ? working : t("Check in", "চেক-ইন করুন")}
                        </Button>
                    </Panel>
                )}

                <Panel title={t("Recent visits", "সাম্প্রতিক উপস্থিতি")}>
                    {visits.length === 0 ? (
                        <Empty>
                            {t("No visits yet.", "এখনো কোনো উপস্থিতি নেই।")}
                        </Empty>
                    ) : (
                        <ul className="divide-y divide-border text-sm">
                            {visits.map((visit) => (
                                <li
                                    key={visit.id}
                                    className="flex flex-wrap justify-between gap-2 py-3"
                                >
                                    <span className="font-medium text-foreground">
                                        {visit.hospital}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {dateTime(visit.checked_in_at)} –{" "}
                                        {visit.checked_out_at
                                            ? time(visit.checked_out_at)
                                            : visit.id === openId
                                              ? t("now", "এখন")
                                              : t(
                                                    "no check-out",
                                                    "চেক-আউট নেই",
                                                )}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
            </div>
        </AppLayout>
    );
}
