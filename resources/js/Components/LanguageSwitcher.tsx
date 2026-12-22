import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { router, usePage } from "@inertiajs/react";
import { Languages } from "lucide-react";

interface Language {
    code: string;
    name: string;
}

interface LanguageProps {
    locale: string;
    languages: Language[];
}

/** Icon button that moves to the next available language on each click. */
export default function LanguageSwitcher() {
    const { locale, languages } = usePage().props as unknown as LanguageProps;
    const { t } = useText();

    if (languages.length < 2) {
        return null;
    }

    const switchLanguage = () => {
        const current = languages.findIndex(({ code }) => code === locale);
        const next = languages[(current + 1) % languages.length];

        router.get(
            `/language/${next.code}`,
            {},
            { preserveState: true, preserveScroll: true },
        );
    };

    return (
        <Button
            type="button"
            variant="ghost"
            size="icon"
            title={t("Change language", "ভাষা বদলান")}
            className="h-9 w-9 rounded-md"
            onClick={switchLanguage}
        >
            <Languages className="h-5 w-5" />
            <span className="sr-only">
                {t("Change language", "ভাষা বদলান")}
            </span>
        </Button>
    );
}
