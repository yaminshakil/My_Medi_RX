import { Button } from "@/Components/ui/button";
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuTrigger,
} from "@/Components/ui/dropdown-menu";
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

/** Icon button that opens the list of available languages. */
export default function LanguageSwitcher() {
    const { locale, languages } = usePage().props as unknown as LanguageProps;
    const { t } = useText();

    if (languages.length < 2) {
        return null;
    }

    const switchLanguage = (code: string) => {
        if (code === locale) {
            return;
        }

        router.get(
            `/language/${code}`,
            {},
            { preserveState: true, preserveScroll: true },
        );
    };

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    title={t("Change language", "ভাষা বদলান")}
                    className="h-9 w-9 rounded-md"
                >
                    <Languages className="h-5 w-5" />
                    <span className="sr-only">
                        {t("Change language", "ভাষা বদলান")}
                    </span>
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <DropdownMenuRadioGroup
                    value={locale}
                    onValueChange={switchLanguage}
                >
                    {languages.map(({ code, name }) => (
                        <DropdownMenuRadioItem
                            key={code}
                            value={code}
                            lang={code}
                            className={
                                code === locale ? "bg-accent font-medium" : ""
                            }
                        >
                            {name}
                        </DropdownMenuRadioItem>
                    ))}
                </DropdownMenuRadioGroup>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
