import {
    AdminPage,
    Problem,
    StatusTag,
    Tag,
    type Tone,
} from "@/Components/admin/ui";
import {
    ConfirmButton,
    Empty,
    Field,
    Panel,
    fieldClass,
} from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { cn } from "@/lib/utils";
import { router, useForm } from "@inertiajs/react";
import axios from "axios";
import { Bot } from "lucide-react";
import { type FormEvent, useState } from "react";

type Entry = {
    id: number;
    title: string;
    category: string | null;
    keywords: string[];
    content: string;
    is_active: boolean;
};

type Rule = {
    id: number;
    name: string;
    symptoms: string[];
    min_matches: number;
    urgency: string;
    advice: string;
    advice_bn: string | null;
    specialty: string | null;
    is_active: boolean;
};

type Behaviour = {
    enabled: boolean;
    tone: string;
    length: string;
    instructions: string;
};

type Props = {
    entries: Entry[];
    rules: Rule[];
    behaviour: Behaviour;
    options: { tones: string[]; lengths: string[]; urgencies: string[] };
    aiReady: boolean;
};

const words = (text: string) =>
    text
        .split(/[,\n،]/)
        .map((word) => word.trim())
        .filter(Boolean);

/** The first message about a list of words, whichever word it belongs to. */
const listError = (errors: Record<string, string | undefined>, key: string) =>
    errors[key] ??
    Object.entries(errors).find(([name]) => name.startsWith(`${key}.`))?.[1];

function useNames() {
    const { t } = useText();

    return {
        urgency: {
            emergency: t("Emergency", "জরুরি অবস্থা"),
            urgent: t("Urgent, today", "আজই দেখানো দরকার"),
            see_doctor: t("See a doctor", "ডাক্তার দেখান"),
            self_care: t("Care at home", "বাড়িতে যত্ন"),
        } as Record<string, string>,
        tone: {
            friendly: t("Friendly", "বন্ধুসুলভ"),
            professional: t("Professional", "পেশাদার"),
            simple: t("Very simple words", "খুব সহজ ভাষা"),
        } as Record<string, string>,
        length: {
            short: t("Short", "ছোট"),
            medium: t("Medium", "মাঝারি"),
            detailed: t("Detailed", "বিস্তারিত"),
        } as Record<string, string>,
    };
}

const URGENCY_TONES: Record<string, Tone> = {
    emergency: "bad",
    urgent: "warn",
    see_doctor: "info",
    self_care: "good",
};

function EntryForm({
    entry,
    onDone,
}: {
    entry: Entry | null;
    onDone: () => void;
}) {
    const { t } = useText();
    const form = useForm({
        title: entry?.title ?? "",
        category: entry?.category ?? "",
        keywords: entry?.keywords.join(", ") ?? "",
        content: entry?.content ?? "",
        is_active: entry?.is_active ?? true,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const save = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            keywords: words(data.keywords),
        }));
        const options = { preserveScroll: true, onSuccess: onDone };

        if (entry) {
            form.put(
                route("admin.chatbot-knowledge.entries.update", entry.id),
                options,
            );
        } else {
            form.post(route("admin.chatbot-knowledge.entries.store"), options);
        }
    };

    return (
        <form
            onSubmit={save}
            className="mb-6 grid gap-4 rounded-lg border p-4 sm:grid-cols-2"
        >
            <Field label={t("Title", "শিরোনাম")}>
                <input
                    required
                    maxLength={150}
                    className={fieldClass}
                    value={form.data.title}
                    onChange={(event) =>
                        form.setData("title", event.target.value)
                    }
                />
                <Problem>{errors.title}</Problem>
            </Field>
            <Field label={t("Topic (optional)", "বিষয় (ঐচ্ছিক)")}>
                <input
                    maxLength={60}
                    className={fieldClass}
                    value={form.data.category}
                    onChange={(event) =>
                        form.setData("category", event.target.value)
                    }
                />
                <Problem>{errors.category}</Problem>
            </Field>
            <Field
                className="sm:col-span-2"
                label={t("Keywords", "মূল শব্দ")}
                hint={t(
                    "Separate with commas, in English and Bangla: dengue, ডেঙ্গু",
                    "কমা দিয়ে আলাদা করুন, ইংরেজি ও বাংলায়: dengue, ডেঙ্গু",
                )}
            >
                <input
                    required
                    className={fieldClass}
                    value={form.data.keywords}
                    onChange={(event) =>
                        form.setData("keywords", event.target.value)
                    }
                />
                <Problem>{listError(errors, "keywords")}</Problem>
            </Field>
            <Field
                className="sm:col-span-2"
                label={t("What the chatbot should know", "চ্যাটবট যা জানবে")}
            >
                <textarea
                    required
                    rows={6}
                    maxLength={10000}
                    className={fieldClass}
                    value={form.data.content}
                    onChange={(event) =>
                        form.setData("content", event.target.value)
                    }
                />
                <Problem>{errors.content}</Problem>
            </Field>
            <label className="flex items-center gap-2 text-sm text-foreground">
                <input
                    type="checkbox"
                    className="size-4 accent-primary"
                    checked={form.data.is_active}
                    onChange={(event) =>
                        form.setData("is_active", event.target.checked)
                    }
                />
                {t("In use", "ব্যবহার হবে")}
            </label>
            <div className="flex gap-2 sm:col-span-2">
                <Button type="submit" disabled={form.processing}>
                    {t("Save", "সংরক্ষণ")}
                </Button>
                <Button type="button" variant="outline" onClick={onDone}>
                    {t("Cancel", "বাতিল")}
                </Button>
            </div>
        </form>
    );
}

function RuleForm({
    rule,
    urgencies,
    onDone,
}: {
    rule: Rule | null;
    urgencies: string[];
    onDone: () => void;
}) {
    const { t } = useText();
    const names = useNames();
    const form = useForm({
        name: rule?.name ?? "",
        symptoms: rule?.symptoms.join(", ") ?? "",
        min_matches: String(rule?.min_matches ?? 1),
        urgency: rule?.urgency ?? "see_doctor",
        advice: rule?.advice ?? "",
        advice_bn: rule?.advice_bn ?? "",
        specialty: rule?.specialty ?? "",
        is_active: rule?.is_active ?? true,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const save = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            symptoms: words(data.symptoms),
        }));
        const options = { preserveScroll: true, onSuccess: onDone };

        if (rule) {
            form.put(
                route("admin.chatbot-knowledge.rules.update", rule.id),
                options,
            );
        } else {
            form.post(route("admin.chatbot-knowledge.rules.store"), options);
        }
    };

    return (
        <form
            onSubmit={save}
            className="mb-6 grid gap-4 rounded-lg border p-4 sm:grid-cols-2"
        >
            <Field label={t("Name", "নাম")}>
                <input
                    required
                    maxLength={150}
                    className={fieldClass}
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData("name", event.target.value)
                    }
                />
                <Problem>{errors.name}</Problem>
            </Field>
            <Field label={t("How urgent", "কতটা জরুরি")}>
                <select
                    className={fieldClass}
                    value={form.data.urgency}
                    onChange={(event) =>
                        form.setData("urgency", event.target.value)
                    }
                >
                    {urgencies.map((urgency) => (
                        <option key={urgency} value={urgency}>
                            {names.urgency[urgency]}
                        </option>
                    ))}
                </select>
                <Problem>{errors.urgency}</Problem>
            </Field>
            <Field
                className="sm:col-span-2"
                label={t("Symptoms", "উপসর্গ")}
                hint={t(
                    "Separate with commas, in English and Bangla: chest pain, বুকে ব্যথা",
                    "কমা দিয়ে আলাদা করুন, ইংরেজি ও বাংলায়: chest pain, বুকে ব্যথা",
                )}
            >
                <input
                    required
                    className={fieldClass}
                    value={form.data.symptoms}
                    onChange={(event) =>
                        form.setData("symptoms", event.target.value)
                    }
                />
                <Problem>{listError(errors, "symptoms")}</Problem>
            </Field>
            <Field
                label={t("How many must be named", "কয়টি উপসর্গ মিলতে হবে")}
                hint={t(
                    "Count English and Bangla words separately.",
                    "ইংরেজি ও বাংলা শব্দ আলাদা গোনা হয়।",
                )}
            >
                <input
                    type="number"
                    required
                    min={1}
                    max={10}
                    className={fieldClass}
                    value={form.data.min_matches}
                    onChange={(event) =>
                        form.setData("min_matches", event.target.value)
                    }
                />
                <Problem>{errors.min_matches}</Problem>
            </Field>
            <Field
                label={t(
                    "Suitable specialist (optional)",
                    "উপযুক্ত বিশেষজ্ঞ (ঐচ্ছিক)",
                )}
            >
                <input
                    maxLength={100}
                    className={fieldClass}
                    value={form.data.specialty}
                    onChange={(event) =>
                        form.setData("specialty", event.target.value)
                    }
                />
                <Problem>{errors.specialty}</Problem>
            </Field>
            <Field label={t("Advice in English", "ইংরেজি পরামর্শ")}>
                <textarea
                    required
                    rows={4}
                    maxLength={3000}
                    className={fieldClass}
                    value={form.data.advice}
                    onChange={(event) =>
                        form.setData("advice", event.target.value)
                    }
                />
                <Problem>{errors.advice}</Problem>
            </Field>
            <Field label={t("Advice in Bangla", "বাংলা পরামর্শ")}>
                <textarea
                    rows={4}
                    maxLength={3000}
                    className={fieldClass}
                    value={form.data.advice_bn}
                    onChange={(event) =>
                        form.setData("advice_bn", event.target.value)
                    }
                />
                <Problem>{errors.advice_bn}</Problem>
            </Field>
            <label className="flex items-center gap-2 text-sm text-foreground">
                <input
                    type="checkbox"
                    className="size-4 accent-primary"
                    checked={form.data.is_active}
                    onChange={(event) =>
                        form.setData("is_active", event.target.checked)
                    }
                />
                {t("In use", "ব্যবহার হবে")}
            </label>
            <div className="flex gap-2 sm:col-span-2">
                <Button type="submit" disabled={form.processing}>
                    {t("Save", "সংরক্ষণ")}
                </Button>
                <Button type="button" variant="outline" onClick={onDone}>
                    {t("Cancel", "বাতিল")}
                </Button>
            </div>
        </form>
    );
}

function BehaviourForm({
    behaviour,
    options,
}: Pick<Props, "behaviour" | "options">) {
    const { t } = useText();
    const names = useNames();
    const form = useForm(behaviour);

    return (
        <Panel
            title={t("How it behaves", "আচরণ")}
            hint={t(
                "The built-in safety rules always stay on: it never gives a diagnosis or changes a medicine.",
                "মূল নিরাপত্তার নিয়ম সবসময় চালু থাকে: এটি রোগ নির্ণয় করে না বা ওষুধ বদলায় না।",
            )}
        >
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put(route("admin.chatbot-knowledge.behaviour"), {
                        preserveScroll: true,
                    });
                }}
                className="grid gap-4 sm:grid-cols-2"
            >
                <label className="flex items-center gap-2 text-sm font-medium text-foreground sm:col-span-2">
                    <input
                        type="checkbox"
                        className="size-4 accent-primary"
                        checked={form.data.enabled}
                        onChange={(event) =>
                            form.setData("enabled", event.target.checked)
                        }
                    />
                    {t("The chatbot is on", "চ্যাটবট চালু")}
                </label>
                <Field label={t("Way of talking", "কথা বলার ধরন")}>
                    <select
                        className={fieldClass}
                        value={form.data.tone}
                        onChange={(event) =>
                            form.setData("tone", event.target.value)
                        }
                    >
                        {options.tones.map((tone) => (
                            <option key={tone} value={tone}>
                                {names.tone[tone]}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label={t("Length of answers", "উত্তরের দৈর্ঘ্য")}>
                    <select
                        className={fieldClass}
                        value={form.data.length}
                        onChange={(event) =>
                            form.setData("length", event.target.value)
                        }
                    >
                        {options.lengths.map((length) => (
                            <option key={length} value={length}>
                                {names.length[length]}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field
                    className="sm:col-span-2"
                    label={t(
                        "Extra instructions (optional)",
                        "বাড়তি নির্দেশনা (ঐচ্ছিক)",
                    )}
                >
                    <textarea
                        rows={3}
                        maxLength={4000}
                        className={fieldClass}
                        value={form.data.instructions}
                        onChange={(event) =>
                            form.setData("instructions", event.target.value)
                        }
                    />
                    <Problem>{form.errors.instructions}</Problem>
                </Field>
                <div>
                    <Button type="submit" disabled={form.processing}>
                        {t("Save", "সংরক্ষণ")}
                    </Button>
                </div>
            </form>
        </Panel>
    );
}

function TryIt() {
    const { t } = useText();
    const names = useNames();
    const [message, setMessage] = useState("");
    const [busy, setBusy] = useState(false);
    const [failed, setFailed] = useState(false);
    const [result, setResult] = useState<{
        rules: { id: number; name: string; urgency: string }[];
        entries: { id: number; title: string }[];
        answer: string | null;
    } | null>(null);
    const ask = async (event: FormEvent) => {
        event.preventDefault();
        setBusy(true);
        setFailed(false);

        try {
            const response = await axios.post(
                route("admin.chatbot-knowledge.try"),
                { message },
            );
            setResult(response.data);
        } catch {
            setFailed(true);
        } finally {
            setBusy(false);
        }
    };

    return (
        <Panel
            title={t("Try a question", "একটি প্রশ্ন করে দেখুন")}
            hint={t(
                "Shows which of your information and advice a question finds.",
                "একটি প্রশ্নে আপনার দেওয়া কোন তথ্য ও পরামর্শ পাওয়া যায় তা দেখায়।",
            )}
        >
            <form onSubmit={ask} className="flex flex-col gap-2 sm:flex-row">
                <input
                    required
                    maxLength={1000}
                    aria-label={t("Question", "প্রশ্ন")}
                    className={fieldClass}
                    value={message}
                    onChange={(event) => setMessage(event.target.value)}
                />
                <Button type="submit" disabled={busy}>
                    {t("Try", "দেখুন")}
                </Button>
            </form>
            {failed && (
                <Problem>
                    {t(
                        "That did not work. Try again.",
                        "কাজ করেনি। আবার চেষ্টা করুন।",
                    )}
                </Problem>
            )}
            {result && (
                <div className="mt-4 space-y-3 text-sm" aria-live="polite">
                    <div className="flex flex-wrap gap-2">
                        {result.rules.map((rule) => (
                            <Tag
                                key={`r${rule.id}`}
                                tone={URGENCY_TONES[rule.urgency] ?? "plain"}
                            >
                                {rule.name} · {names.urgency[rule.urgency]}
                            </Tag>
                        ))}
                        {result.entries.map((entry) => (
                            <Tag key={`e${entry.id}`} tone="plain">
                                {entry.title}
                            </Tag>
                        ))}
                    </div>
                    {result.answer ? (
                        <p className="rounded-lg bg-muted p-3 whitespace-pre-line text-foreground">
                            {result.answer}
                        </p>
                    ) : (
                        <Empty>
                            {t(
                                "Nothing you added fits this question.",
                                "আপনার দেওয়া কোনো তথ্য এই প্রশ্নের সাথে মেলে না।",
                            )}
                        </Empty>
                    )}
                </div>
            )}
        </Panel>
    );
}

export default function ChatbotKnowledge({
    entries,
    rules,
    behaviour,
    options,
    aiReady,
}: Props) {
    const { t, number } = useText();
    const names = useNames();
    const [entry, setEntry] = useState<Entry | "new" | null>(null);
    const [rule, setRule] = useState<Rule | "new" | null>(null);
    const row = "flex flex-wrap items-start justify-between gap-3 py-4";

    return (
        <AdminPage
            icon={Bot}
            title={t("Chatbot knowledge", "চ্যাটবটের তথ্যভান্ডার")}
            intro={t(
                "Teach the health chatbot: reference information, advice for symptoms, and how it talks. Let a doctor check medical text first.",
                "স্বাস্থ্য চ্যাটবটকে শেখান: তথ্য, উপসর্গের পরামর্শ ও কথা বলার ধরন। চিকিৎসার লেখা আগে একজন ডাক্তারকে দিয়ে দেখিয়ে নিন।",
            )}
            href={route("admin.chatbot-knowledge.index")}
        >
            {!aiReady && (
                <p className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
                    {t(
                        "No AI key is set, so the chatbot can answer only from what you add here.",
                        "AI key দেওয়া নেই, তাই চ্যাটবট শুধু এখানে দেওয়া তথ্য থেকে উত্তর দিতে পারে।",
                    )}
                </p>
            )}
            <div className="grid gap-6 lg:grid-cols-2">
                <BehaviourForm behaviour={behaviour} options={options} />
                <TryIt />
            </div>
            <Panel
                title={t("Symptoms and advice", "উপসর্গ ও পরামর্শ")}
                hint={t(
                    "The most urgent advice always comes first.",
                    "সবচেয়ে জরুরি পরামর্শ সবসময় আগে দেখায়।",
                )}
                action={
                    <Button size="sm" onClick={() => setRule("new")}>
                        {t("Add", "যোগ করুন")}
                    </Button>
                }
            >
                {rule && (
                    <RuleForm
                        key={rule === "new" ? "new" : rule.id}
                        rule={rule === "new" ? null : rule}
                        urgencies={options.urgencies}
                        onDone={() => setRule(null)}
                    />
                )}
                {rules.length === 0 ? (
                    <Empty>
                        {t(
                            "No symptom advice yet.",
                            "এখনো উপসর্গের পরামর্শ নেই।",
                        )}
                    </Empty>
                ) : (
                    <ul className="divide-y">
                        {rules.map((item) => (
                            <li
                                key={item.id}
                                className={cn(
                                    row,
                                    !item.is_active && "opacity-70",
                                )}
                            >
                                <div className="min-w-0 flex-1 text-sm">
                                    <p className="flex flex-wrap items-center gap-2 font-medium text-foreground">
                                        {item.name}
                                        <Tag
                                            tone={
                                                URGENCY_TONES[item.urgency] ??
                                                "plain"
                                            }
                                        >
                                            {names.urgency[item.urgency]}
                                        </Tag>
                                        {!item.is_active && (
                                            <StatusTag status="inactive" />
                                        )}
                                    </p>
                                    <p className="mt-1 text-muted-foreground">
                                        {item.symptoms.join(", ")} (
                                        {t(
                                            `at least ${number(item.min_matches)}`,
                                            `অন্তত ${number(item.min_matches)}টি`,
                                        )}
                                        )
                                    </p>
                                    <p className="mt-1 line-clamp-2 text-foreground">
                                        {t(
                                            item.advice,
                                            item.advice_bn || item.advice,
                                        )}
                                    </p>
                                </div>
                                <div className="flex gap-2">
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => setRule(item)}
                                    >
                                        {t("Edit", "সম্পাদনা")}
                                    </Button>
                                    <ConfirmButton
                                        question={t(
                                            "Delete it?",
                                            "মুছে ফেলবেন?",
                                        )}
                                        onConfirm={() =>
                                            router.delete(
                                                route(
                                                    "admin.chatbot-knowledge.rules.destroy",
                                                    item.id,
                                                ),
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        {t("Delete", "মুছুন")}
                                    </ConfirmButton>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </Panel>
            <Panel
                title={t("Reference information", "তথ্য")}
                action={
                    <Button size="sm" onClick={() => setEntry("new")}>
                        {t("Add", "যোগ করুন")}
                    </Button>
                }
            >
                {entry && (
                    <EntryForm
                        key={entry === "new" ? "new" : entry.id}
                        entry={entry === "new" ? null : entry}
                        onDone={() => setEntry(null)}
                    />
                )}
                {entries.length === 0 ? (
                    <Empty>{t("No information yet.", "এখনো তথ্য নেই।")}</Empty>
                ) : (
                    <ul className="divide-y">
                        {entries.map((item) => (
                            <li
                                key={item.id}
                                className={cn(
                                    row,
                                    !item.is_active && "opacity-70",
                                )}
                            >
                                <div className="min-w-0 flex-1 text-sm">
                                    <p className="flex flex-wrap items-center gap-2 font-medium text-foreground">
                                        {item.title}
                                        {item.category && (
                                            <Tag tone="plain">
                                                {item.category}
                                            </Tag>
                                        )}
                                        {!item.is_active && (
                                            <StatusTag status="inactive" />
                                        )}
                                    </p>
                                    <p className="mt-1 text-muted-foreground">
                                        {item.keywords.join(", ")}
                                    </p>
                                    <p className="mt-1 line-clamp-2 text-foreground">
                                        {item.content}
                                    </p>
                                </div>
                                <div className="flex gap-2">
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => setEntry(item)}
                                    >
                                        {t("Edit", "সম্পাদনা")}
                                    </Button>
                                    <ConfirmButton
                                        question={t(
                                            "Delete it?",
                                            "মুছে ফেলবেন?",
                                        )}
                                        onConfirm={() =>
                                            router.delete(
                                                route(
                                                    "admin.chatbot-knowledge.entries.destroy",
                                                    item.id,
                                                ),
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        {t("Delete", "মুছুন")}
                                    </ConfirmButton>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </Panel>
        </AdminPage>
    );
}
