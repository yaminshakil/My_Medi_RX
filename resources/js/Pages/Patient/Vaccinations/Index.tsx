import {
    ConfirmButton,
    Empty,
    Field,
    Loading,
    type Message,
    Notice,
    PageIntro,
    Panel,
    ProfileNeeded,
    fieldClass,
} from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import AppLayout from "@/Layouts/app-layout";
import { today, useText } from "@/lib/bilingual";
import { patientData, problem, send } from "@/lib/patient-api";
import { cn } from "@/lib/utils";
import { Head, Link } from "@inertiajs/react";
import { Plus, Syringe } from "lucide-react";
import { type FormEvent, useCallback, useEffect, useState } from "react";

type Vaccination = {
    id: number;
    vaccine: string | null;
    code: string | null;
    description: string | null;
    dose_number: number;
    scheduled_date: string | null;
    given_on: string | null;
    status: "scheduled" | "overdue" | "completed" | "cancelled" | "missed";
};

type Person = {
    child_id: number | null;
    name: string;
    date_of_birth: string | null;
    gender: string | null;
    records: Vaccination[];
};

type Optional = {
    id: number;
    name: string;
    code: string | null;
    description: string | null;
};

type Plan = { people: Person[]; optional: Optional[] };

const DAYS_SOON = 30;

const BANGLA_DESCRIPTIONS: Record<string, string> = {
    HEPB: "হেপাটাইটিস বি। আগে টিকা না নেওয়া বড়দের জন্য; ডাক্তারকে জিজ্ঞেস করুন।",
    FLU: "মৌসুমি ফ্লু। বছরে একবার; ডাক্তারকে জিজ্ঞেস করুন।",
};

/** The national vaccines in Bangla; others keep the name staff gave them. */
const BANGLA_NAMES: Record<string, string> = {
    BCG: "বিসিজি",
    OPV0: "ওপিভি (জন্মের ডোজ)",
    PENTA: "পেন্টাভ্যালেন্ট",
    OPV: "ওপিভি (পোলিও)",
    PCV: "পিসিভি (নিউমোনিয়া)",
    IPV: "আইপিভি (পোলিও ইনজেকশন)",
    MR: "এমআর (হাম-রুবেলা)",
    TCV: "টিসিভি (টাইফয়েড)",
    HPV: "এইচপিভি (জরায়ুমুখের ক্যান্সার)",
    TD: "টিডি (ধনুষ্টংকার-ডিপথেরিয়া)",
    HEPB: "হেপাটাইটিস বি",
    FLU: "ফ্লু",
};

export default function Vaccinations({ hasProfile }: { hasProfile: boolean }) {
    const text = useText();
    const { t } = text;
    const [plan, setPlan] = useState<Plan | null>(null);
    const [chosen, setChosen] = useState<number | null>(null);
    const [addingChild, setAddingChild] = useState(false);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState<Message>(null);
    const [failed, setFailed] = useState(false);

    const load = useCallback(async () => {
        const { data } = await patientData<{ data: Plan }>("immunizations");
        setPlan(data);
    }, []);

    useEffect(() => {
        if (hasProfile) {
            load().catch(() => setFailed(true));
        }
    }, [hasProfile, load]);

    const run = async (action: () => Promise<unknown>, done?: string) => {
        setBusy(true);
        setMessage(null);

        try {
            await action();
            await load();

            if (done) {
                setMessage({ kind: "good", text: done });
            }

            return true;
        } catch (error) {
            setMessage({
                kind: "bad",
                text: problem(
                    error,
                    text,
                    t(
                        "That did not work. Check the date and try again.",
                        "কাজটি হয়নি। তারিখ দেখে আবার চেষ্টা করুন।",
                    ),
                ),
            });

            return false;
        } finally {
            setBusy(false);
        }
    };

    const title = t("Vaccinations", "টিকা");
    const person =
        plan?.people.find(({ child_id }) => child_id === chosen) ??
        plan?.people[0];

    return (
        <AppLayout breadcrumbs={[{ title, href: "/patient/vaccinations" }]}>
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageIntro icon={Syringe} title={title}>
                    {t(
                        "Vaccines for you and your children, with a reminder a week before, the day before and on the day.",
                        "আপনার ও আপনার সন্তানদের টিকা। এক সপ্তাহ আগে, আগের দিন এবং টিকার দিনে মনে করিয়ে দেওয়া হবে।",
                    )}
                </PageIntro>

                {!hasProfile ? (
                    <ProfileNeeded />
                ) : (
                    <>
                        <Notice message={message} />
                        {failed && (
                            <Notice
                                message={{
                                    kind: "bad",
                                    text: t(
                                        "The vaccinations could not be loaded. Refresh the page.",
                                        "টিকার তালিকা লোড করা যায়নি। পাতাটি আবার খুলুন।",
                                    ),
                                }}
                            />
                        )}
                        {!plan && !failed && <Loading />}

                        {plan && person && (
                            <>
                                <div className="flex flex-wrap gap-2">
                                    {plan.people.map((other) => (
                                        <Button
                                            key={other.child_id ?? "me"}
                                            type="button"
                                            className="h-auto min-h-9 max-w-full whitespace-normal"
                                            variant={
                                                other === person
                                                    ? "default"
                                                    : "outline"
                                            }
                                            aria-pressed={other === person}
                                            onClick={() => {
                                                setChosen(other.child_id);
                                                setMessage(null);
                                            }}
                                        >
                                            {other.child_id === null
                                                ? t("Me", "আমি")
                                                : other.name}
                                        </Button>
                                    ))}
                                    <Button
                                        type="button"
                                        variant="outline"
                                        aria-expanded={addingChild}
                                        onClick={() =>
                                            setAddingChild(!addingChild)
                                        }
                                    >
                                        <Plus
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        {t("Add a child", "সন্তান যোগ করুন")}
                                    </Button>
                                </div>

                                {addingChild && (
                                    <ChildForm
                                        busy={busy}
                                        onSave={async (child) => {
                                            const saved = await run(
                                                async () => {
                                                    const { data } =
                                                        await send<{
                                                            data: {
                                                                id: number;
                                                            };
                                                        }>(
                                                            "immunizations/children",
                                                            child,
                                                        );
                                                    setChosen(data.id);
                                                },
                                                t(
                                                    "Child added with the full vaccination plan.",
                                                    "সন্তান ও তার পুরো টিকার তালিকা যোগ হয়েছে।",
                                                ),
                                            );

                                            if (saved) {
                                                setAddingChild(false);
                                            }
                                        }}
                                    />
                                )}

                                <PersonPlan
                                    key={person.child_id ?? "me"}
                                    person={person}
                                    busy={busy}
                                    run={run}
                                    onRemoved={() => setChosen(null)}
                                />

                                {person.child_id === null &&
                                    plan.optional.length > 0 && (
                                        <OptionalVaccines
                                            vaccines={plan.optional}
                                            busy={busy}
                                            run={run}
                                        />
                                    )}

                                <p className="text-xs text-muted-foreground">
                                    {t(
                                        "Dates follow the national immunization timetable (EPI). The health worker or your doctor decides the final date, for example after an illness or a late dose.",
                                        "তারিখগুলো জাতীয় টিকাদান কর্মসূচি (ইপিআই) অনুযায়ী। অসুস্থতা বা দেরি হলে চূড়ান্ত তারিখ স্বাস্থ্যকর্মী বা ডাক্তার ঠিক করবেন।",
                                    )}
                                </p>
                            </>
                        )}
                    </>
                )}
            </div>
        </AppLayout>
    );
}

type Run = (action: () => Promise<unknown>, done?: string) => Promise<boolean>;

function PersonPlan({
    person,
    busy,
    run,
    onRemoved,
}: {
    person: Person;
    busy: boolean;
    run: Run;
    onRemoved: () => void;
}) {
    const { t, number, date } = useText();
    const waiting = person.records.filter(({ status }) =>
        ["scheduled", "overdue", "missed"].includes(status),
    );
    const given = person.records.filter(({ status }) => status === "completed");
    const dismissed = person.records.filter(
        ({ status }) => status === "cancelled",
    );
    const needsDetails =
        person.child_id === null && (!person.date_of_birth || !person.gender);

    return (
        <div className="grid gap-6 xl:grid-cols-[minmax(0,1.4fr)_minmax(18rem,1fr)]">
            <Panel
                title={t("Coming up", "সামনের টিকা")}
                hint={
                    person.date_of_birth
                        ? t(
                              `Born ${date(person.date_of_birth)}`,
                              `জন্ম ${date(person.date_of_birth)}`,
                          )
                        : undefined
                }
                action={
                    person.child_id === null ? (
                        !needsDetails && (
                            <Button
                                type="button"
                                variant="outline"
                                disabled={busy}
                                onClick={() =>
                                    run(
                                        () => send("immunizations/plan"),
                                        t(
                                            "Checked. New vaccines for your age are listed below.",
                                            "দেখা হয়েছে। আপনার বয়সের নতুন টিকা থাকলে নিচে দেখা যাবে।",
                                        ),
                                    )
                                }
                            >
                                {t(
                                    "Find vaccines for my age",
                                    "আমার বয়সের টিকা দেখুন",
                                )}
                            </Button>
                        )
                    ) : (
                        <ConfirmButton
                            question={t(
                                "Delete this child and the plan?",
                                "সন্তান ও টিকার তালিকা মুছবেন?",
                            )}
                            disabled={busy}
                            onConfirm={async () => {
                                if (
                                    await run(
                                        () =>
                                            send(
                                                `immunizations/children/${person.child_id}`,
                                                {},
                                                "delete",
                                            ),
                                        t(
                                            "Child removed.",
                                            "মুছে ফেলা হয়েছে।",
                                        ),
                                    )
                                ) {
                                    onRemoved();
                                }
                            }}
                        >
                            {t("Remove child", "সন্তান মুছুন")}
                        </ConfirmButton>
                    )
                }
            >
                {needsDetails ? (
                    <Empty>
                        {t(
                            "Add your date of birth and gender to your profile to see the vaccines for you.",
                            "আপনার জন্য টিকা দেখতে প্রোফাইলে জন্ম তারিখ ও লিঙ্গ দিন।",
                        )}{" "}
                        <Link
                            href={route("patients.profile.create")}
                            className="font-medium text-primary underline"
                        >
                            {t("Open my profile", "প্রোফাইল খুলুন")}
                        </Link>
                    </Empty>
                ) : waiting.length === 0 ? (
                    <Empty>
                        {person.records.length === 0
                            ? t(
                                  "Press “Find vaccines for my age” to make your list.",
                                  "তালিকা বানাতে “আমার বয়সের টিকা দেখুন” চাপুন।",
                              )
                            : t("Nothing is due.", "এখন কোনো টিকা বাকি নেই।")}
                    </Empty>
                ) : (
                    <ul className="grid gap-3">
                        {waiting.map((record) => (
                            <WaitingDose
                                key={record.id}
                                record={record}
                                bornOn={person.date_of_birth}
                                busy={busy}
                                run={run}
                            />
                        ))}
                    </ul>
                )}
            </Panel>

            <Panel title={t("Already given", "দেওয়া হয়েছে")}>
                {given.length === 0 ? (
                    <Empty>
                        {t(
                            "Mark a dose as given to see it here.",
                            "টিকা দেওয়া হলে চিহ্ন দিন, এখানে দেখা যাবে।",
                        )}
                    </Empty>
                ) : (
                    <ul className="grid gap-2">
                        {given.map((record) => (
                            <li
                                key={record.id}
                                className="flex flex-wrap items-center justify-between gap-2 text-sm"
                            >
                                <span className="text-foreground">
                                    <VaccineName record={record} />{" "}
                                    <span className="text-muted-foreground">
                                        · {t("dose", "ডোজ")}{" "}
                                        {number(record.dose_number)} ·{" "}
                                        {record.given_on &&
                                            date(record.given_on)}
                                    </span>
                                </span>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    disabled={busy}
                                    onClick={() =>
                                        run(() =>
                                            send(
                                                `immunizations/${record.id}/reopen`,
                                            ),
                                        )
                                    }
                                >
                                    {t("Undo", "ফিরিয়ে নিন")}
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
                {dismissed.length > 0 && (
                    <details className="mt-4 text-sm">
                        <summary className="cursor-pointer text-muted-foreground">
                            {t(
                                `Not needed (${dismissed.length})`,
                                `লাগবে না (${number(dismissed.length)})`,
                            )}
                        </summary>
                        <ul className="mt-2 grid gap-1">
                            {dismissed.map((record) => (
                                <li
                                    key={record.id}
                                    className="flex items-center justify-between gap-2 text-foreground"
                                >
                                    <span>
                                        <VaccineName record={record} /> ·{" "}
                                        {t("dose", "ডোজ")}{" "}
                                        {number(record.dose_number)}
                                    </span>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        disabled={busy}
                                        onClick={() =>
                                            run(() =>
                                                send(
                                                    `immunizations/${record.id}/reopen`,
                                                ),
                                            )
                                        }
                                    >
                                        {t("Bring back", "ফিরিয়ে আনুন")}
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    </details>
                )}
            </Panel>
        </div>
    );
}

function VaccineName({ record }: { record: Vaccination }) {
    const { isBangla } = useText();

    return (
        <>{(isBangla && BANGLA_NAMES[record.code ?? ""]) || record.vaccine}</>
    );
}

function WaitingDose({
    record,
    bornOn,
    busy,
    run,
}: {
    record: Vaccination;
    bornOn: string | null;
    busy: boolean;
    run: Run;
}) {
    const { t, number, date } = useText();
    const [recording, setRecording] = useState(false);
    const [givenOn, setGivenOn] = useState(today);
    const daysLeft = record.scheduled_date
        ? Math.round(
              (Date.parse(record.scheduled_date) - Date.parse(today())) /
                  86_400_000,
          )
        : null;
    const overdue = daysLeft !== null && daysLeft < 0;

    return (
        <li className="rounded-lg border border-sidebar-border/70 p-3">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="font-medium text-foreground">
                        <VaccineName record={record} /> · {t("dose", "ডোজ")}{" "}
                        {number(record.dose_number)}
                    </p>
                    <p className="mt-0.5 text-sm text-muted-foreground">
                        {record.scheduled_date && date(record.scheduled_date)}{" "}
                        {daysLeft !== null && daysLeft <= DAYS_SOON && (
                            <span
                                className={cn(
                                    "ml-1 rounded-full px-2 py-0.5 text-xs font-medium",
                                    overdue
                                        ? "bg-rose-100 text-rose-900 dark:bg-rose-950 dark:text-rose-100"
                                        : "bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-100",
                                )}
                            >
                                {overdue
                                    ? t("Overdue", "সময় পেরিয়েছে")
                                    : daysLeft === 0
                                      ? t("Today", "আজ")
                                      : t(
                                            `In ${daysLeft} days`,
                                            `${number(daysLeft)} দিন পরে`,
                                        )}
                            </span>
                        )}
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        size="sm"
                        variant={recording ? "outline" : "default"}
                        aria-expanded={recording}
                        onClick={() => setRecording(!recording)}
                    >
                        {recording
                            ? t("Cancel", "বাতিল")
                            : t("Given", "দেওয়া হয়েছে")}
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        disabled={busy}
                        onClick={() =>
                            run(() =>
                                send(`immunizations/${record.id}/dismiss`),
                            )
                        }
                    >
                        {t("Not needed", "লাগবে না")}
                    </Button>
                </div>
            </div>
            {recording && (
                <form
                    className="mt-3 flex flex-wrap items-end gap-2 border-t border-sidebar-border/70 pt-3"
                    onSubmit={(event) => {
                        event.preventDefault();
                        void run(
                            () =>
                                send(`immunizations/${record.id}/complete`, {
                                    given_on: givenOn,
                                }),
                            t(
                                "Recorded. Later doses were moved if needed.",
                                "রেকর্ড হয়েছে। দরকার হলে পরের ডোজের তারিখ বদলানো হয়েছে।",
                            ),
                        );
                    }}
                >
                    <Field label={t("Given on", "কবে দেওয়া হয়েছে")}>
                        <input
                            type="date"
                            className={fieldClass}
                            value={givenOn}
                            min={bornOn ?? undefined}
                            max={today()}
                            onChange={(event) => setGivenOn(event.target.value)}
                            required
                        />
                    </Field>
                    <Button type="submit" disabled={busy}>
                        {t("Save", "সেভ করুন")}
                    </Button>
                </form>
            )}
        </li>
    );
}

function ChildForm({
    busy,
    onSave,
}: {
    busy: boolean;
    onSave: (child: Record<string, string>) => Promise<void>;
}) {
    const { t } = useText();
    const [child, setChild] = useState({
        name: "",
        date_of_birth: "",
        gender: "female",
    });

    const save = (event: FormEvent) => {
        event.preventDefault();
        void onSave(child);
    };

    return (
        <Panel title={t("Add a child", "সন্তান যোগ করুন")}>
            <form
                onSubmit={save}
                className="grid items-end gap-4 sm:grid-cols-[2fr_1fr_1fr_auto]"
            >
                <Field label={t("Name", "নাম")}>
                    <input
                        className={fieldClass}
                        value={child.name}
                        onChange={(event) =>
                            setChild({ ...child, name: event.target.value })
                        }
                        maxLength={255}
                        required
                    />
                </Field>
                <Field label={t("Date of birth", "জন্ম তারিখ")}>
                    <input
                        type="date"
                        className={fieldClass}
                        value={child.date_of_birth}
                        max={today()}
                        onChange={(event) =>
                            setChild({
                                ...child,
                                date_of_birth: event.target.value,
                            })
                        }
                        required
                    />
                </Field>
                <Field label={t("Gender", "লিঙ্গ")}>
                    <select
                        className={fieldClass}
                        value={child.gender}
                        onChange={(event) =>
                            setChild({ ...child, gender: event.target.value })
                        }
                    >
                        <option value="female">{t("Girl", "মেয়ে")}</option>
                        <option value="male">{t("Boy", "ছেলে")}</option>
                        <option value="other">{t("Other", "অন্যান্য")}</option>
                    </select>
                </Field>
                <Button type="submit" disabled={busy}>
                    {t("Add", "যোগ করুন")}
                </Button>
            </form>
        </Panel>
    );
}

function OptionalVaccines({
    vaccines,
    busy,
    run,
}: {
    vaccines: Optional[];
    busy: boolean;
    run: Run;
}) {
    const { t } = useText();
    const [start, setStart] = useState(today);

    return (
        <Panel
            title={t("Other adult vaccines", "বড়দের অন্যান্য টিকা")}
            hint={t(
                "Not part of the national programme. Ask a doctor whether you need them.",
                "এগুলো জাতীয় কর্মসূচির অংশ নয়। আপনার দরকার কি না ডাক্তারকে জিজ্ঞেস করুন।",
            )}
        >
            <Field
                label={t("First dose on", "প্রথম ডোজের দিন")}
                className="mb-4 max-w-48"
            >
                <input
                    type="date"
                    className={fieldClass}
                    value={start}
                    min={today()}
                    onChange={(event) => setStart(event.target.value)}
                />
            </Field>
            <ul className="grid gap-3">
                {vaccines.map((vaccine) => (
                    <li
                        key={vaccine.id}
                        className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-sidebar-border/70 p-3"
                    >
                        <span className="min-w-0 text-sm text-foreground">
                            <span className="font-medium">
                                {t(
                                    vaccine.name,
                                    BANGLA_NAMES[vaccine.code ?? ""] ??
                                        vaccine.name,
                                )}
                            </span>
                            {vaccine.description && (
                                <span className="block text-muted-foreground">
                                    {t(
                                        vaccine.description,
                                        BANGLA_DESCRIPTIONS[
                                            vaccine.code ?? ""
                                        ] ?? vaccine.description,
                                    )}
                                </span>
                            )}
                        </span>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={busy || !start}
                            onClick={() =>
                                run(
                                    () =>
                                        send("immunizations/optional", {
                                            vaccine_id: vaccine.id,
                                            start_date: start,
                                        }),
                                    t("Vaccination added.", "টিকা যোগ হয়েছে।"),
                                )
                            }
                        >
                            {t("Add", "যোগ করুন")}
                        </Button>
                    </li>
                ))}
            </ul>
        </Panel>
    );
}
