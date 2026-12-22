import NewPatientForm, {
    type FoundPatient,
} from "@/Components/doctor/new-patient-form";
import { Panel } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { useWord } from "@/lib/words";
import { Link } from "@inertiajs/react";
import { Select } from "antd";
import axios from "axios";
import { CalendarPlus, Repeat, UserPlus } from "lucide-react";
import { useEffect, useRef, useState } from "react";

export type Vital = Record<string, string | number | null> & { id: number };

export type SelectedPatient = FoundPatient & {
    mobile: string | null;
    gender: string | null;
    age: { y: number | null; m: number | null } | null;
    vital: Vital | null;
    prescriptions: { id: number }[];
    appointment: {
        id: number;
        appointment_number: string;
        appointmentdatetime: string;
    } | null;
};

const MINIMUM = 3;

/** Finds the patient by mobile number, name or Patient ID, or registers a new one. */
export default function PatientPicker({
    patient,
    onSelect,
    onAddAppointment,
    addingAppointment,
    isFollowUp,
}: {
    patient: SelectedPatient | null;
    onSelect: (patient: SelectedPatient | null) => void;
    onAddAppointment: () => void;
    addingAppointment: boolean;
    /** A follow-up is for the patient of the earlier prescription, so the patient stays. */
    isFollowUp: boolean;
}) {
    const { t, dateTime } = useText();
    const word = useWord();
    const [search, setSearch] = useState("");
    const [found, setFound] = useState<SelectedPatient[]>([]);
    const [searching, setSearching] = useState(false);
    const [failed, setFailed] = useState(false);
    const [registering, setRegistering] = useState<string | null>(null);
    // Leaving the search field empties it, but a new patient's details start from what was typed.
    const typed = useRef("");
    const term = search.trim();

    // Look the patient up on the server a moment after typing stops.
    useEffect(() => {
        // Never offer someone who does not match what is typed now.
        setFound([]);
        setFailed(false);

        if (term.length < MINIMUM) {
            setSearching(false);

            return;
        }

        const request = new AbortController();
        setSearching(true);
        const timer = setTimeout(() => {
            axios
                .get<SelectedPatient[]>(route("prescriptions.patients"), {
                    params: { search: term },
                    signal: request.signal,
                })
                .then(({ data }) => {
                    setFound(data);
                    setSearching(false);
                })
                .catch((error) => {
                    if (!axios.isCancel(error)) {
                        setSearching(false);
                        setFailed(true);
                    }
                });
        }, 300);

        return () => {
            clearTimeout(timer);
            request.abort();
        };
    }, [term]);

    const hint =
        term.length < MINIMUM
            ? t(
                  "Type a mobile number, name or Patient ID.",
                  "মোবাইল নম্বর, নাম বা রোগীর আইডি লিখুন।",
              )
            : searching
              ? t("Searching…", "খোঁজা হচ্ছে…")
              : failed
                ? t(
                      "The search did not work. Try again.",
                      "খোঁজা যায়নি। আবার চেষ্টা করুন।",
                  )
                : t("No patient found.", "রোগী পাওয়া যায়নি।");
    // While searching only matches are offered; otherwise the chosen patient.
    const options = term || !patient ? found : [patient];

    return (
        <Panel>
            {!isFollowUp && (
                <div className="flex flex-wrap items-end gap-3">
                    <div className="grid min-w-0 flex-1 basis-64 gap-1.5">
                        <label
                            htmlFor="patient"
                            className="font-semibold text-foreground"
                        >
                            {t("Find patient", "রোগী খুঁজুন")}
                        </label>
                        <Select
                            id="patient"
                            allowClear
                            showSearch
                            className="!h-10 w-full"
                            placeholder={t(
                                "Mobile number, name or Patient ID",
                                "মোবাইল নম্বর, নাম বা রোগীর আইডি",
                            )}
                            value={patient?.id}
                            onChange={(id: number | undefined) => {
                                setSearch("");
                                typed.current = "";
                                onSelect(
                                    found.find((one) => one.id === id) ?? null,
                                );
                            }}
                            searchValue={search}
                            onSearch={(value) => {
                                setSearch(value);

                                if (value) {
                                    typed.current = value;
                                }
                            }}
                            loading={searching}
                            filterOption={false}
                            notFoundContent={
                                <div className="py-1 whitespace-normal text-foreground">
                                    <p role="status">{hint}</p>
                                    {term.length >= MINIMUM &&
                                        !searching &&
                                        !failed && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                className="mt-2"
                                                onMouseDown={(event) =>
                                                    event.preventDefault()
                                                }
                                                onClick={() =>
                                                    setRegistering(term)
                                                }
                                            >
                                                {t(
                                                    "Register this patient",
                                                    "এই রোগীকে নিবন্ধন করুন",
                                                )}
                                            </Button>
                                        )}
                                </div>
                            }
                            options={options.map((one) => ({
                                value: one.id,
                                label: `${one.mobile ?? ""} · ${one.name} · ${one.patient_number}`,
                            }))}
                        />
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => setRegistering(typed.current)}
                    >
                        <UserPlus className="size-4" aria-hidden="true" />
                        {t("New patient", "নতুন রোগী")}
                    </Button>
                </div>
            )}

            {registering !== null && (
                <div className="mt-4">
                    <NewPatientForm
                        typed={registering}
                        onCancel={() => setRegistering(null)}
                        onReady={(registered) => {
                            setRegistering(null);
                            setSearch("");
                            onSelect(registered as SelectedPatient);
                        }}
                    />
                </div>
            )}

            {patient && registering === null && (
                <div
                    className={
                        isFollowUp
                            ? "flex flex-wrap items-center justify-between gap-4"
                            : "mt-4 flex flex-wrap items-center justify-between gap-4 border-t pt-4"
                    }
                >
                    <div className="text-sm">
                        <Link
                            href={route("patients.show", patient.id)}
                            className="text-base font-semibold text-foreground underline-offset-2 hover:underline"
                        >
                            {patient.name}
                        </Link>
                        <p className="text-muted-foreground">
                            {[
                                patient.patient_number,
                                patient.age?.y != null &&
                                    t(
                                        `${patient.age.y} years`,
                                        `${patient.age.y} বছর`,
                                    ),
                                word(patient.gender),
                                patient.mobile,
                            ]
                                .filter(Boolean)
                                .join(" · ")}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-3 text-sm">
                        {patient.appointment ? (
                            <p className="text-muted-foreground">
                                {t("Appointment", "অ্যাপয়েন্টমেন্ট")}{" "}
                                <span className="text-foreground">
                                    {patient.appointment.appointment_number}
                                </span>
                                {patient.appointment.appointmentdatetime &&
                                    ` · ${dateTime(`${patient.appointment.appointmentdatetime.replace(" ", "T").slice(0, 16)}:00+06:00`)}`}
                            </p>
                        ) : (
                            !isFollowUp && (
                                <Button
                                    type="button"
                                    disabled={addingAppointment}
                                    onClick={onAddAppointment}
                                >
                                    <CalendarPlus
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {t(
                                        "Add appointment now",
                                        "এখনই অ্যাপয়েন্টমেন্ট দিন",
                                    )}
                                </Button>
                            )
                        )}
                        {!isFollowUp &&
                            patient.prescriptions[0] &&
                            patient.appointment && (
                                <Button variant="outline" asChild>
                                    <Link
                                        href={route("prescriptions.followup", {
                                            id: patient.prescriptions[0].id,
                                            appointment_id:
                                                patient.appointment.id,
                                        })}
                                    >
                                        <Repeat
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        {t(
                                            "Continue last prescription",
                                            "আগের প্রেসক্রিপশন থেকে শুরু",
                                        )}
                                    </Link>
                                </Button>
                            )}
                    </div>
                </div>
            )}
        </Panel>
    );
}
