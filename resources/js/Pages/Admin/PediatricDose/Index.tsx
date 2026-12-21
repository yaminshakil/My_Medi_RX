import {
    Empty,
    Field,
    Loading,
    type Message,
    Notice,
    PageIntro,
    Panel,
    fieldClass,
} from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { problem } from "@/lib/patient-api";
import { type AppPageProps } from "@/types";
import { Head, usePage } from "@inertiajs/react";
import axios from "axios";
import { Baby, Calculator } from "lucide-react";
import {
    type FormEvent,
    useCallback,
    useEffect,
    useMemo,
    useState,
} from "react";

/** One medicine, form and reason with a dose rule approved by a clinician. */
type Rule = {
    medicineId: number;
    medicineName: string | null;
    formulation: string;
    indication: string;
};

type Result = {
    doseMg: number;
    volumeMl: number;
    route: string | null;
    doseIntervalHours: number | null;
    maxDosesPer24Hours: number | null;
    sourceReference: string | null;
    formulation: string;
    childWeightKg: number;
    childAgeMonths: number;
};

type Past = {
    calculationId: string;
    medicineName: string | null;
    formulation: string;
    childWeightKg: number;
    childAgeMonths: number;
    doseMg: number | null;
    volumeMl: number | null;
    calculatedAt: string | null;
};

const EMPTY = {
    medicineId: "",
    formulation: "",
    indication: "",
    weight: "",
    years: "",
    months: "",
};

function unique(values: string[]): string[] {
    return [...new Set(values)];
}

export default function PediatricDoseIndex() {
    const text = useText();
    const { t, number, date } = text;
    const { auth } = usePage<AppPageProps & { auth: { jwt_token: string } }>()
        .props;
    const [rules, setRules] = useState<Rule[] | null>(null);
    const [recent, setRecent] = useState<Past[]>([]);
    const [form, setForm] = useState(EMPTY);
    const [result, setResult] = useState<Result | null>(null);
    const [message, setMessage] = useState<Message>(null);
    const [busy, setBusy] = useState(false);

    const api = useMemo(
        () =>
            axios.create({
                baseURL: "/api/v1/pediatric-dose",
                headers: {
                    Authorization: `Bearer ${auth.jwt_token}`,
                    Accept: "application/json",
                },
            }),
        [auth.jwt_token],
    );

    const loadRecent = useCallback(async () => {
        const response = await api.get<{ data: Past[] }>("/recent", {
            params: { limit: 10 },
        });
        setRecent(response.data.data);
    }, [api]);

    useEffect(() => {
        api.get<{ data: Rule[] }>("/medicines")
            .then((response) => setRules(response.data.data))
            .catch(() => {
                setRules([]);
                setMessage({
                    kind: "bad",
                    text: t(
                        "The medicines could not be loaded. Refresh the page.",
                        "ওষুধের তালিকা লোড করা যায়নি। পাতাটি আবার খুলুন।",
                    ),
                });
            });
        loadRecent().catch(() => undefined);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [api, loadRecent]);

    const medicines = [
        ...new Map(
            (rules ?? []).map((rule) => [rule.medicineId, rule.medicineName]),
        ),
    ];
    const ofMedicine = (rules ?? []).filter(
        (rule) => String(rule.medicineId) === form.medicineId,
    );
    const formulations = unique(ofMedicine.map((rule) => rule.formulation));
    const indications = unique(
        ofMedicine
            .filter((rule) => rule.formulation === form.formulation)
            .map((rule) => rule.indication),
    );

    // A changed answer must never stay next to an old result.
    const change = (values: Partial<typeof EMPTY>) => {
        setForm((current) => ({ ...current, ...values }));
        setResult(null);
        setMessage(null);
    };

    const chooseFormulation = (medicineId: string, formulation: string) => {
        const reasons = unique(
            (rules ?? [])
                .filter(
                    (rule) =>
                        String(rule.medicineId) === medicineId &&
                        rule.formulation === formulation,
                )
                .map((rule) => rule.indication),
        );

        change({
            medicineId,
            formulation,
            indication: reasons.length === 1 ? reasons[0] : "",
        });
    };

    const chooseMedicine = (medicineId: string) => {
        const forms = unique(
            (rules ?? [])
                .filter((rule) => String(rule.medicineId) === medicineId)
                .map((rule) => rule.formulation),
        );

        chooseFormulation(medicineId, forms.length === 1 ? forms[0] : "");
    };

    const calculate = async (event: FormEvent) => {
        event.preventDefault();
        setBusy(true);
        setResult(null);
        setMessage(null);

        try {
            const response = await api.post<{ data: Result }>("/calculate", {
                medicineId: Number(form.medicineId),
                formulation: form.formulation,
                indication: form.indication,
                childWeightKg: Number(form.weight),
                childAgeMonths:
                    Number(form.years || 0) * 12 + Number(form.months || 0),
            });
            setResult(response.data.data);
            loadRecent().catch(() => undefined);
        } catch (error) {
            setMessage({
                kind: "bad",
                text: problem(
                    error,
                    text,
                    t(
                        "No safe dose could be worked out for this age and weight. Ask a doctor.",
                        "এই বয়স ও ওজনের জন্য নিরাপদ ডোজ বের করা যায়নি। ডাক্তারকে জিজ্ঞেস করুন।",
                    ),
                ),
            });
        } finally {
            setBusy(false);
        }
    };

    const age = (months: number) =>
        [
            months >= 12 &&
                `${number(Math.floor(months / 12))} ${t("y", "বছর")}`,
            (months % 12 > 0 || months === 0) &&
                `${number(months % 12)} ${t("mo", "মাস")}`,
        ]
            .filter(Boolean)
            .join(" ");
    const title = t("Child dose calculator", "শিশুর ডোজ ক্যালকুলেটর");

    return (
        <AppLayout breadcrumbs={[{ title, href: "/admin/pediatric-dose" }]}>
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageIntro icon={Baby} title={title}>
                    {t(
                        "Works out a dose from the child’s exact age and weight, using only rules approved by a clinician.",
                        "শিশুর সঠিক বয়স ও ওজন থেকে ডোজ বের করে। শুধু চিকিৎসকের অনুমোদিত নিয়ম ব্যবহার হয়।",
                    )}
                </PageIntro>

                <div className="grid gap-6 xl:grid-cols-[minmax(0,1.4fr)_minmax(18rem,1fr)]">
                    <Panel>
                        {rules === null ? (
                            <Loading />
                        ) : medicines.length === 0 ? (
                            <Empty>
                                {t(
                                    "No approved dose rules yet. A doctor or admin has to add and approve them first.",
                                    "এখনো কোনো অনুমোদিত ডোজের নিয়ম নেই। আগে ডাক্তার বা অ্যাডমিনকে তা যোগ ও অনুমোদন করতে হবে।",
                                )}
                            </Empty>
                        ) : (
                            <form onSubmit={calculate} className="grid gap-4">
                                <Field label={t("Medicine", "ওষুধ")}>
                                    <select
                                        className={fieldClass}
                                        value={form.medicineId}
                                        onChange={(event) =>
                                            chooseMedicine(event.target.value)
                                        }
                                        required
                                    >
                                        <option value="">
                                            {t("Choose", "বেছে নিন")}
                                        </option>
                                        {medicines.map(([id, name]) => (
                                            <option key={id} value={id}>
                                                {name}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <Field label={t("Form", "ধরন")}>
                                        <select
                                            className={fieldClass}
                                            value={form.formulation}
                                            onChange={(event) =>
                                                chooseFormulation(
                                                    form.medicineId,
                                                    event.target.value,
                                                )
                                            }
                                            disabled={!form.medicineId}
                                            required
                                        >
                                            <option value="">
                                                {t("Choose", "বেছে নিন")}
                                            </option>
                                            {formulations.map((value) => (
                                                <option key={value}>
                                                    {value}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                    <Field
                                        label={t(
                                            "Given for",
                                            "কেন দেওয়া হচ্ছে",
                                        )}
                                    >
                                        <select
                                            className={fieldClass}
                                            value={form.indication}
                                            onChange={(event) =>
                                                change({
                                                    indication:
                                                        event.target.value,
                                                })
                                            }
                                            disabled={!form.formulation}
                                            required
                                        >
                                            <option value="">
                                                {t("Choose", "বেছে নিন")}
                                            </option>
                                            {indications.map((value) => (
                                                <option key={value}>
                                                    {value}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                </div>
                                <div className="grid grid-cols-2 gap-4 sm:grid-cols-3">
                                    <Field label={t("Age: years", "বয়স: বছর")}>
                                        <input
                                            type="number"
                                            inputMode="numeric"
                                            className={fieldClass}
                                            min="0"
                                            max="18"
                                            value={form.years}
                                            onChange={(event) =>
                                                change({
                                                    years: event.target.value,
                                                })
                                            }
                                            required={!form.months}
                                        />
                                    </Field>
                                    <Field label={t("and months", "ও মাস")}>
                                        <input
                                            type="number"
                                            inputMode="numeric"
                                            className={fieldClass}
                                            min="0"
                                            max="11"
                                            value={form.months}
                                            onChange={(event) =>
                                                change({
                                                    months: event.target.value,
                                                })
                                            }
                                            required={!form.years}
                                        />
                                    </Field>
                                    <Field
                                        label={t("Weight (kg)", "ওজন (কেজি)")}
                                        className="col-span-2 sm:col-span-1"
                                    >
                                        <input
                                            type="number"
                                            inputMode="decimal"
                                            className={fieldClass}
                                            min="0.5"
                                            max="150"
                                            step="0.01"
                                            value={form.weight}
                                            onChange={(event) =>
                                                change({
                                                    weight: event.target.value,
                                                })
                                            }
                                            required
                                        />
                                    </Field>
                                </div>
                                <Notice message={message} />
                                <Button
                                    type="submit"
                                    disabled={busy}
                                    className="w-fit"
                                >
                                    <Calculator
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {busy
                                        ? t("Working it out…", "হিসাব হচ্ছে…")
                                        : t(
                                              "Work out the dose",
                                              "ডোজ বের করুন",
                                          )}
                                </Button>
                            </form>
                        )}
                    </Panel>

                    <Panel title={t("Dose", "ডোজ")} className="h-fit">
                        {result ? (
                            <div role="status">
                                <p className="text-3xl font-semibold text-foreground">
                                    {number(result.volumeMl)} {t("ml", "মিলি")}
                                </p>
                                <p className="mt-1 text-muted-foreground">
                                    = {number(result.doseMg)}{" "}
                                    {t("mg each time", "মিগ্রা প্রতিবার")}
                                </p>
                                <dl className="mt-4 grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                                    {(
                                        [
                                            [
                                                t("Form", "ধরন"),
                                                result.formulation,
                                            ],
                                            [t("How", "কীভাবে"), result.route],
                                            [
                                                t("Every", "কত পর পর"),
                                                result.doseIntervalHours &&
                                                    `${number(result.doseIntervalHours)} ${t("hours", "ঘণ্টা")}`,
                                            ],
                                            [
                                                t(
                                                    "At most in 24 hours",
                                                    "২৪ ঘণ্টায় সর্বোচ্চ",
                                                ),
                                                result.maxDosesPer24Hours &&
                                                    `${number(result.maxDosesPer24Hours)} ${t("times", "বার")}`,
                                            ],
                                            [
                                                t("Child", "শিশু"),
                                                `${age(result.childAgeMonths)}, ${number(result.childWeightKg)} ${t("kg", "কেজি")}`,
                                            ],
                                            [
                                                t("Source", "উৎস"),
                                                result.sourceReference,
                                            ],
                                        ] as const
                                    )
                                        .filter(([, value]) => value)
                                        .map(([name, value]) => (
                                            <div
                                                key={name}
                                                className="contents"
                                            >
                                                <dt className="text-muted-foreground">
                                                    {name}
                                                </dt>
                                                <dd className="text-foreground">
                                                    {value}
                                                </dd>
                                            </div>
                                        ))}
                                </dl>
                            </div>
                        ) : (
                            <Empty>
                                {t(
                                    "The dose appears here.",
                                    "ডোজ এখানে দেখা যাবে।",
                                )}
                            </Empty>
                        )}
                        <p className="mt-4 text-xs text-muted-foreground">
                            {t(
                                "Check the strength on the bottle and ask a doctor or pharmacist before giving it. This does not replace medical advice.",
                                "খাওয়ানোর আগে বোতলের শক্তি মিলিয়ে নিন এবং ডাক্তার বা ফার্মাসিস্টকে জিজ্ঞেস করুন। এটি চিকিৎসকের পরামর্শের বিকল্প নয়।",
                            )}
                        </p>
                    </Panel>
                </div>

                {recent.length > 0 && (
                    <Panel title={t("Earlier calculations", "আগের হিসাব")}>
                        <ul className="grid gap-3">
                            {recent.map((item) => (
                                <li
                                    key={item.calculationId}
                                    className="flex flex-wrap justify-between gap-2 rounded-lg border border-sidebar-border/70 p-3 text-sm"
                                >
                                    <span>
                                        <span className="font-medium text-foreground">
                                            {item.medicineName} ·{" "}
                                            {item.formulation}
                                        </span>
                                        <span className="block text-muted-foreground">
                                            {age(item.childAgeMonths)},{" "}
                                            {number(item.childWeightKg)}{" "}
                                            {t("kg", "কেজি")}
                                            {item.calculatedAt &&
                                                ` · ${date(item.calculatedAt)}`}
                                        </span>
                                    </span>
                                    <span className="font-medium text-foreground">
                                        {item.volumeMl !== null &&
                                            `${number(item.volumeMl)} ${t("ml", "মিলি")}`}
                                        {item.doseMg !== null &&
                                            ` (${number(item.doseMg)} ${t("mg", "মিগ্রা")})`}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                )}
            </div>
        </AppLayout>
    );
}
