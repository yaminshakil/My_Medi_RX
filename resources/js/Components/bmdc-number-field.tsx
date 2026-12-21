import InputError from "@/Components/input-error";
import { Input } from "@/Components/ui/input";
import { Label } from "@/Components/ui/label";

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
    return (
        <div className="grid gap-2">
            <Label htmlFor="registration_no">BMDC registration number</Label>
            <Input
                id="registration_no"
                type="text"
                autoComplete="off"
                value={value}
                onChange={(e) => onChange(e.target.value)}
                onBlur={(e) => onChange(formatBmdc(e.target.value))}
                disabled={disabled}
                placeholder="e.g. A-12345"
                aria-invalid={!!error}
                aria-describedby="registration_no_hint"
            />
            <p
                id="registration_no_hint"
                className="text-xs text-muted-foreground"
            >
                As printed on the Bangladesh Medical &amp; Dental Council
                certificate: <strong>A-</strong> and digits for doctors (e.g.
                A-12345), <strong>B-</strong> and digits for dentists (e.g.
                B-1234).
            </p>
            <InputError message={error} />
        </div>
    );
}
