import { X } from "lucide-react";
import { useText } from "@/lib/bilingual";
import { useWord } from "@/lib/words";

export default function GynaeHistorySidebar({ gynaeHistory, setGynaeHistory }) {
    const { t } = useText();
    const word = useWord();
    if (!gynaeHistory) return null;

    const fields = [
        { label: t("Marital Status", "বৈবাহিক অবস্থা"), key: "marital_status" },
        {
            label: t("Marriage Duration", "বিবাহিত জীবন"),
            key: "marriage_duration",
        },
        {
            label: t("Consanguinity", "রক্তের সম্পর্কে বিবাহ"),
            key: "consanguinity",
        },
        { label: t("Menarche Age", "প্রথম মাসিকের বয়স"), key: "menarche_age" },
        { label: t("LMP", "শেষ মাসিক"), key: "lmp" },
        { label: t("Cycle", "চক্র"), key: "cycle" },
        { label: t("Flow", "রক্তস্রাব"), key: "flow" },
        {
            label: t("Dysmenorrhea", "মাসিকে ব্যথা"),
            key: "dysmenorrhea",
            isBoolean: true,
        },
        {
            label: t("Contraceptive Use", "জন্মনিয়ন্ত্রণ ব্যবহার"),
            key: "contraceptive_use",
            isBoolean: true,
        },
        { label: t("Gravida", "মোট গর্ভধারণ"), key: "gravida" },
        { label: t("Para", "মোট প্রসব"), key: "para" },
        { label: t("Abortion", "গর্ভপাত"), key: "abortion" },
        { label: t("Living Children", "জীবিত সন্তান"), key: "living_children" },
        { label: t("EDD", "প্রসবের সম্ভাব্য তারিখ"), key: "edd" },
        { label: t("Antenatal Checkup", "গর্ভকালীন চেকআপ"), key: "anc" },
        { label: t("Other History", "অন্যান্য ইতিহাস"), key: "other_history" },
    ];

    const nonEmptyFields = fields.filter((field) => {
        const val = gynaeHistory[field.key];
        if (field.isBoolean) return val === true; // only include if true
        return val !== "" && val !== null && val !== undefined;
    });

    if (nonEmptyFields.length === 0)
        return (
            <p className="text-sm text-muted-foreground">
                {t("No history recorded.", "কোনো ইতিহাস লেখা নেই।")}
            </p>
        );

    const handleRemove = (key, isBoolean = false) => {
        if (!setGynaeHistory) return;
        setGynaeHistory({
            ...gynaeHistory,
            [key]: isBoolean ? false : "",
        });
    };

    return (
        <ul className="ml-0 space-y-2 text-sm">
            {nonEmptyFields.map((field, idx) => {
                const value = field.isBoolean
                    ? word("Yes")
                    : word(String(gynaeHistory[field.key]));
                return (
                    <li
                        key={idx}
                        className="relative flex items-center justify-between pl-4"
                    >
                        <span className="absolute top-1 left-0 h-2 w-2 rounded-full bg-gray-600"></span>
                        <span>
                            <strong>{field.label}:</strong> {value}
                        </span>
                        <button
                            type="button"
                            className="ml-2 p-1 text-red-600 hover:text-red-800"
                            onClick={() =>
                                handleRemove(field.key, field.isBoolean)
                            }
                        >
                            <X size={14} />
                        </button>
                    </li>
                );
            })}
        </ul>
    );
}
