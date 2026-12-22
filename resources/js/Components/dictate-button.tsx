import { useText } from "@/lib/bilingual";
import { type SpokenLanguage, canDictate, useDictation } from "@/lib/speech";
import { cn } from "@/lib/utils";
import { Mic, Square } from "lucide-react";
import { useRef, useState } from "react";

const REMEMBERED = "dictation-language";

function savedLanguage(isBangla: boolean): SpokenLanguage {
    const saved = localStorage.getItem(REMEMBERED);

    return saved === "en-US" || saved === "bn-BD"
        ? saved
        : isBangla
          ? "bn-BD"
          : "en-US";
}

/** Speaks into a text field, in English or Bangla, after whatever is already there. */
export default function DictateButton({
    value,
    onChange,
    label,
    className,
}: {
    value: string | null | undefined;
    onChange: (text: string) => void;
    /** The name of the field, for people who cannot see where the button is. */
    label: string;
    className?: string;
}) {
    const { t, isBangla } = useText();
    const [supported] = useState(canDictate);
    const [language, setLanguage] = useState<SpokenLanguage>(() =>
        savedLanguage(isBangla),
    );
    const before = useRef("");
    const { listening, failed, start, stop } = useDictation((spoken) =>
        onChange(before.current + spoken),
    );

    if (!supported) {
        return null;
    }

    const toggle = () => {
        if (listening) {
            stop();

            return;
        }

        const written = (value ?? "").trimEnd();
        before.current = written ? `${written} ` : "";
        start(language);
    };

    const switchLanguage = () => {
        const next = language === "en-US" ? "bn-BD" : "en-US";
        localStorage.setItem(REMEMBERED, next);
        setLanguage(next);
    };

    return (
        <span className={cn("inline-flex items-center gap-1", className)}>
            <button
                type="button"
                onClick={toggle}
                aria-pressed={listening}
                aria-label={
                    listening
                        ? t(`Stop speaking: ${label}`, `বলা শেষ: ${label}`)
                        : t(`Speak: ${label}`, `মুখে বলুন: ${label}`)
                }
                className={cn(
                    "inline-flex size-8 items-center justify-center rounded-md border",
                    listening
                        ? "animate-pulse border-rose-600 bg-rose-600 text-white"
                        : "border-input bg-background text-foreground hover:bg-accent",
                )}
            >
                {listening ? (
                    <Square className="size-3.5" aria-hidden="true" />
                ) : (
                    <Mic className="size-4" aria-hidden="true" />
                )}
            </button>
            <button
                type="button"
                onClick={switchLanguage}
                disabled={listening}
                aria-label={t("Change the spoken language", "বলার ভাষা বদলান")}
                className="h-8 rounded-md px-1.5 text-xs font-medium text-muted-foreground hover:bg-accent disabled:opacity-50"
            >
                {language === "en-US" ? "EN" : "বাংলা"}
            </button>
            {failed && (
                <span role="alert" className="text-xs text-destructive">
                    {t("Allow the microphone", "মাইক্রোফোনের অনুমতি দিন")}
                </span>
            )}
        </span>
    );
}
