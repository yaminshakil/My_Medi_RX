import InputError from "@/Components/input-error";
import { Input } from "@/Components/ui/input";
import { Label } from "@/Components/ui/label";
import { useText } from "@/lib/bilingual";

/** Same clean-up the server does: " a 12345 " becomes "A-12345". */
export function formatBmdc(value: string): string {
    const match = value.trim().match(/^([AaBb])\s*-?\s*(\d+)$/);

    return match ? `${match[1].toUpperCase()}-${match[2]}` : value.trim();
}

type Props = {
    value: string;
    onChange: (value: string) => void;
    error?: string;
    disabled?: boolean;
};

/** The BMDC number, its hint and its error, for the doctor profile forms. */
export default function BmdcNumberField({
    value,
    onChange,
    error,
    disabled,
}: Props) {
    const { t } = useText();

    return (
        <div className="grid gap-2">
            <Label htmlFor="registration_no">
                {t("BMDC registration number", "বিএমডিসি নিবন্ধন নম্বর")}
            </Label>
            <Input
                id="registration_no"
                type="text"
                autoComplete="off"
                value={value}
                onChange={(e) => onChange(e.target.value)}
                onBlur={(e) => onChange(formatBmdc(e.target.value))}
                disabled={disabled}
                placeholder={t("e.g. A-12345", "যেমন A-12345")}
                aria-invalid={!!error}
                aria-describedby="registration_no_hint"
            />
            <p
                id="registration_no_hint"
                className="text-xs text-muted-foreground"
            >
                {t(
                    "As printed on the Bangladesh Medical & Dental Council certificate: A- and digits for doctors (e.g. A-12345), B- and digits for dentists (e.g. B-1234).",
                    "বাংলাদেশ মেডিকেল ও ডেন্টাল কাউন্সিলের সনদে যেমন আছে: চিকিৎসকের জন্য A- ও সংখ্যা (যেমন A-12345), দন্ত চিকিৎসকের জন্য B- ও সংখ্যা (যেমন B-1234)।",
                )}
            </p>
            <InputError message={error} />
        </div>
    );
}
