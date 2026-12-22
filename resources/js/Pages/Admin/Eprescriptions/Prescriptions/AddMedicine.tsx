import DictateButton from "@/Components/dictate-button";
import { Field, fieldClass } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import {
    MEAL_TIMES,
    type PrescribedMedicine,
    emptyMedicine,
} from "@/lib/prescription";
import { cn } from "@/lib/utils";
import { Select } from "antd";
import axios from "axios";
import { useEffect, useState } from "react";

type Medicine = {
    id: number;
    brand_name: string;
    generic_name: string | null;
    strength: string | null;
    type: string | null;
};

type Option = { label: string; value: string };

const AMOUNTS = ["0", "1/2", "1", "2", "3"];
const DOSES = ["1+0+1", "1+1+1", "1+0+0", "0+0+1", "1+1+1+1"];
const DURATIONS: [string, string][] = [
    ["3 days", "৩ দিন"],
    ["5 days", "৫ দিন"],
    ["7 days", "৭ দিন"],
    ["14 days", "১৪ দিন"],
    ["1 month", "১ মাস"],
    ["2 months", "২ মাস"],
    ["Continue", "চলবে"],
];

/** The amounts for morning, noon and night, when the dosage is written that way. */
function threeTimes(dosage: string): string[] | null {
    const parts = dosage.split("+").map((part) => part.trim());

    return parts.length === 3 && parts.every((part) => AMOUNTS.includes(part))
        ? parts
        : null;
}

export default function AddMedicine({
    medicine,
    onChange,
    isEditing,
    onSave,
    onCancel,
    doses,
    durations,
}: {
    medicine: PrescribedMedicine;
    onChange: (medicine: PrescribedMedicine) => void;
    isEditing: boolean;
    onSave: () => void;
    onCancel: () => void;
    /** The doctor's own saved doses and durations. */
    doses: Option[];
    durations: Option[];
}) {
    const { t } = useText();
    const [search, setSearch] = useState("");
    const [found, setFound] = useState<Medicine[]>([]);
    const [searching, setSearching] = useState(false);
    const [failed, setFailed] = useState(false);
    const [missing, setMissing] = useState<string[]>([]);
    const term = search.trim();

    // Look the medicine up a moment after typing stops.
    useEffect(() => {
        setFound([]);
        setFailed(false);

        if (term.length < 2) {
            setSearching(false);

            return;
        }

        const request = new AbortController();
        setSearching(true);
        const timer = setTimeout(() => {
            axios
                .get<Medicine[]>(route("prescription.allmedicine"), {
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
        }, 250);

        return () => {
            clearTimeout(timer);
            request.abort();
        };
    }, [term]);

    const change = (values: Partial<PrescribedMedicine>) => {
        onChange({ ...medicine, ...values });
        setMissing([]);
    };

    const choose = (id: number | undefined) => {
        const chosen = found.find((item) => item.id === id);
        setSearch("");

        if (!chosen) {
            onChange(emptyMedicine);

            return;
        }

        change({
            medicine_id: chosen.id,
            brand_name: chosen.brand_name,
            generic_name: chosen.generic_name ?? "",
            strength: chosen.strength ?? "",
            type: chosen.type ?? "",
        });
    };

    const save = () => {
        const required: [string, unknown][] = [
            [t("medicine", "ওষুধ"), medicine.medicine_id],
            [t("form", "ধরন"), medicine.type.trim()],
            [t("strength", "মাত্রা"), medicine.strength.trim()],
            [t("dosage", "ডোজ"), medicine.dosage.trim()],
            [t("duration", "কত দিন"), medicine.duration.trim()],
        ];
        const empty = required
            .filter(([, value]) => !value)
            .map(([name]) => name);
        setMissing(empty);

        if (empty.length === 0) {
            onSave();
        }
    };

    const times = threeTimes(medicine.dosage);
    const savedDoses = [
        ...new Set([...DOSES, ...doses.map(({ value }) => value)]),
    ];
    const savedDurations = durations.filter(
        ({ value }) => !DURATIONS.some(([english]) => english === value),
    );
    const chip = (isChosen: boolean) =>
        cn(
            "rounded-full border px-3 py-1 text-xs font-medium",
            isChosen
                ? "border-primary bg-primary text-primary-foreground"
                : "border-input bg-background text-foreground hover:bg-accent",
        );

    return (
        <div className="grid gap-4 rounded-lg border bg-muted/30 p-4">
            <div className="grid grid-cols-2 gap-4 [&>:first-child]:col-span-2">
                <div className="grid content-start gap-1.5 text-sm font-medium text-foreground">
                    <label htmlFor="medicine">{t("Medicine", "ওষুধ")}</label>
                    <Select
                        id="medicine"
                        allowClear
                        showSearch
                        className="!h-10 w-full"
                        placeholder={t(
                            "Type a brand or generic name",
                            "ব্র্যান্ড বা জেনেরিক নাম লিখুন",
                        )}
                        value={medicine.medicine_id ?? undefined}
                        searchValue={search}
                        onSearch={setSearch}
                        onChange={choose}
                        loading={searching}
                        filterOption={false}
                        optionLabelProp="title"
                        notFoundContent={
                            <p
                                role="status"
                                className="py-1 whitespace-normal text-foreground"
                            >
                                {term.length < 2
                                    ? t(
                                          "Type at least 2 letters.",
                                          "কমপক্ষে ২টি অক্ষর লিখুন।",
                                      )
                                    : searching
                                      ? t("Searching…", "খোঁজা হচ্ছে…")
                                      : failed
                                        ? t(
                                              "The search did not work. Try again.",
                                              "খোঁজা যায়নি। আবার চেষ্টা করুন।",
                                          )
                                        : t(
                                              "No medicine found. You can add it on the Medicines page.",
                                              "ওষুধ পাওয়া যায়নি। ওষুধের পাতায় যোগ করতে পারেন।",
                                          )}
                            </p>
                        }
                        options={
                            term
                                ? found.map((item) => ({
                                      value: item.id,
                                      title: item.brand_name,
                                      label: (
                                          <span className="block py-0.5">
                                              <strong>{item.brand_name}</strong>{" "}
                                              {item.strength}
                                              {item.type && ` · ${item.type}`}
                                              <span className="block text-xs opacity-75">
                                                  {item.generic_name}
                                              </span>
                                          </span>
                                      ),
                                  }))
                                : medicine.medicine_id
                                  ? [
                                        {
                                            value: medicine.medicine_id,
                                            title: medicine.brand_name,
                                            label: (
                                                <span>
                                                    {medicine.brand_name}
                                                </span>
                                            ),
                                        },
                                    ]
                                  : []
                        }
                    />
                    {medicine.generic_name && (
                        <span className="text-xs font-normal text-muted-foreground">
                            {medicine.generic_name}
                        </span>
                    )}
                </div>
                <Field label={t("Form", "ধরন")}>
                    <input
                        className={fieldClass}
                        placeholder={t("Tablet, syrup…", "ট্যাবলেট, সিরাপ…")}
                        value={medicine.type}
                        onChange={(event) =>
                            change({ type: event.target.value })
                        }
                    />
                </Field>
                <Field label={t("Strength", "মাত্রা")}>
                    <input
                        className={fieldClass}
                        placeholder="500 mg"
                        value={medicine.strength}
                        onChange={(event) =>
                            change({ strength: event.target.value })
                        }
                    />
                </Field>
            </div>

            <div className="grid gap-4 xl:grid-cols-2">
                <div className="grid content-start gap-2">
                    <div className="grid grid-cols-3 gap-2">
                        {[
                            t("Morning", "সকাল"),
                            t("Noon", "দুপুর"),
                            t("Night", "রাত"),
                        ].map((name, index) => (
                            <Field key={name} label={name}>
                                <select
                                    className={fieldClass}
                                    value={times?.[index] ?? ""}
                                    onChange={(event) => {
                                        const next = [
                                            ...(times ?? ["0", "0", "0"]),
                                        ];
                                        next[index] = event.target.value;
                                        change({ dosage: next.join("+") });
                                    }}
                                >
                                    {!times && <option value="">–</option>}
                                    {AMOUNTS.map((amount) => (
                                        <option key={amount} value={amount}>
                                            {amount === "1/2" ? "½" : amount}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        ))}
                    </div>
                    <div className="flex flex-wrap gap-1.5">
                        {savedDoses.map((dose) => (
                            <button
                                key={dose}
                                type="button"
                                aria-pressed={medicine.dosage === dose}
                                className={chip(medicine.dosage === dose)}
                                onClick={() => change({ dosage: dose })}
                            >
                                {dose}
                            </button>
                        ))}
                    </div>
                    <input
                        className={fieldClass}
                        aria-label={t("Dosage", "ডোজ")}
                        placeholder={t(
                            "Or write it, e.g. 2 spoons at night",
                            "অথবা লিখুন, যেমন রাতে ২ চামচ",
                        )}
                        value={medicine.dosage}
                        onChange={(event) =>
                            change({ dosage: event.target.value })
                        }
                    />
                </div>
                <div className="grid content-start gap-2">
                    <Field label={t("For how long", "কত দিন")}>
                        <input
                            className={fieldClass}
                            placeholder={t("e.g. 10 days", "যেমন ১০ দিন")}
                            value={medicine.duration}
                            onChange={(event) =>
                                change({ duration: event.target.value })
                            }
                        />
                    </Field>
                    <div className="flex flex-wrap gap-1.5">
                        {DURATIONS.map(([english, bangla]) => (
                            <button
                                key={english}
                                type="button"
                                aria-pressed={medicine.duration === english}
                                className={chip(medicine.duration === english)}
                                onClick={() => change({ duration: english })}
                            >
                                {t(english, bangla)}
                            </button>
                        ))}
                        {savedDurations.map(({ value }) => (
                            <button
                                key={value}
                                type="button"
                                aria-pressed={medicine.duration === value}
                                className={chip(medicine.duration === value)}
                                onClick={() => change({ duration: value })}
                            >
                                {value}
                            </button>
                        ))}
                    </div>
                </div>
            </div>

            <div className="grid gap-4 xl:grid-cols-[1fr_2fr]">
                <Field label={t("With food?", "খাবারের সঙ্গে সম্পর্ক")}>
                    <select
                        className={fieldClass}
                        value={medicine.meal_time}
                        onChange={(event) =>
                            change({ meal_time: event.target.value })
                        }
                    >
                        <option value="">
                            {t("Not specified", "উল্লেখ নেই")}
                        </option>
                        {MEAL_TIMES.map(([english, bangla]) => (
                            <option key={english} value={english}>
                                {t(english, bangla)}
                            </option>
                        ))}
                    </select>
                </Field>
                <div className="grid content-start gap-1.5 text-sm font-medium text-foreground">
                    <label htmlFor="medicine-advice">
                        {t("Special instruction", "বিশেষ নির্দেশনা")}
                    </label>
                    <div className="flex gap-2">
                        <input
                            id="medicine-advice"
                            className={fieldClass}
                            placeholder={t(
                                "e.g. Drink plenty of water",
                                "যেমন বেশি করে পানি পান করুন",
                            )}
                            value={medicine.advice}
                            onChange={(event) =>
                                change({ advice: event.target.value })
                            }
                        />
                        <DictateButton
                            label={t("Special instruction", "বিশেষ নির্দেশনা")}
                            value={medicine.advice}
                            onChange={(advice) => change({ advice })}
                        />
                    </div>
                </div>
            </div>

            {missing.length > 0 && (
                <p role="alert" className="text-sm text-destructive">
                    {t("Still needed:", "আরও লাগবে:")} {missing.join(", ")}
                </p>
            )}
            <div className="flex flex-wrap gap-2">
                <Button type="button" onClick={save}>
                    {isEditing
                        ? t("Update medicine", "ওষুধ হালনাগাদ করুন")
                        : t("Add medicine", "ওষুধ যোগ করুন")}
                </Button>
                {isEditing && (
                    <Button type="button" variant="outline" onClick={onCancel}>
                        {t("Cancel", "বাতিল")}
                    </Button>
                )}
            </div>
        </div>
    );
}
