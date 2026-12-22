import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { Check, Copy } from "lucide-react";
import { useState } from "react";

export type Invitation = { link: string; qr: string; days: number };

/** The private link a new patient scans or receives to open their own account. */
export default function PatientInvitation({
    invitation,
}: {
    invitation: Invitation;
}) {
    const { t, number } = useText();
    const [copied, setCopied] = useState(false);

    const copy = async () => {
        await navigator.clipboard.writeText(invitation.link);
        setCopied(true);
        setTimeout(() => setCopied(false), 2000);
    };

    return (
        <div className="flex flex-wrap items-center gap-4">
            <img
                src={invitation.qr}
                alt={t("Account code", "অ্যাকাউন্টের কোড")}
                className="size-36 rounded-md border bg-white p-1"
            />
            <div className="min-w-0 flex-1 basis-56 text-sm">
                <p className="text-foreground">
                    {t(
                        "The patient scans this with their phone, chooses a password, and sees their prescriptions and reminders.",
                        "রোগী ফোন দিয়ে এটি স্ক্যান করে পাসওয়ার্ড দেবেন, তারপর নিজের প্রেসক্রিপশন ও রিমাইন্ডার দেখবেন।",
                    )}
                </p>
                <p className="mt-1 text-muted-foreground">
                    {t(
                        `Works once, for ${invitation.days} days. Give it only to the patient.`,
                        `একবার কাজ করবে, ${number(invitation.days)} দিন পর্যন্ত। শুধু রোগীকেই দিন।`,
                    )}
                </p>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    className="mt-3"
                    onClick={copy}
                >
                    {copied ? (
                        <Check className="size-4" aria-hidden="true" />
                    ) : (
                        <Copy className="size-4" aria-hidden="true" />
                    )}
                    {copied
                        ? t("Copied", "কপি হয়েছে")
                        : t("Copy link", "লিংক কপি করুন")}
                </Button>
            </div>
        </div>
    );
}
