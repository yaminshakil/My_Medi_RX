import {
    Field,
    type Message,
    Notice,
    PageIntro,
    Panel,
    fieldClass,
} from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { Head, router } from "@inertiajs/react";
import { Lock } from "lucide-react";
import { useState } from "react";

type Props = { locked: boolean; minutes: number };

export default function Security({ locked, minutes }: Props) {
    const { t, number } = useText();
    const [password, setPassword] = useState("");
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState<Message>(null);

    const wrongPassword = t(
        "The password is not correct.",
        "পাসওয়ার্ড সঠিক নয়।",
    );
    const visit = (done: string) => ({
        preserveScroll: true,
        onStart: () => {
            setBusy(true);
            setMessage(null);
        },
        onSuccess: () => {
            setPassword("");
            setMessage({ kind: "good" as const, text: done });
        },
        onError: () =>
            setMessage({ kind: "bad" as const, text: wrongPassword }),
        onFinish: () => setBusy(false),
    });

    const setLock = (on: boolean) =>
        router.put(
            "/patient/security",
            { password, locked: on },
            visit(
                on
                    ? t(
                          "Your health records are locked.",
                          "আপনার স্বাস্থ্য রেকর্ড লক হয়েছে।",
                      )
                    : t("The lock is off.", "লক বন্ধ হয়েছে।"),
            ),
        );

    const title = t("Privacy lock", "গোপনীয়তা লক");

    return (
        <AppLayout breadcrumbs={[{ title, href: "/patient/security" }]}>
            <Head title={title} />
            <div className="flex max-w-3xl flex-1 flex-col gap-6 p-4 md:p-6">
                <PageIntro icon={Lock} title={title}>
                    {t(
                        `Asks for your password before showing prescriptions, medicines, vaccinations, chats and reports. It locks again after ${minutes} minutes without use.`,
                        `প্রেসক্রিপশন, ওষুধ, টিকা, আলাপ ও রিপোর্ট দেখানোর আগে পাসওয়ার্ড চাইবে। ${number(minutes)} মিনিট ব্যবহার না করলে আবার লক হয়ে যাবে।`,
                    )}
                </PageIntro>

                <Notice message={message} />

                <Panel
                    title={
                        locked
                            ? t("The lock is on", "লক চালু আছে")
                            : t("The lock is off", "লক বন্ধ আছে")
                    }
                    action={
                        locked && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() =>
                                    router.post("/patient/security/lock")
                                }
                            >
                                {t("Lock now", "এখনই লক করুন")}
                            </Button>
                        )
                    }
                >
                    <Field
                        label={t("Your password", "আপনার পাসওয়ার্ড")}
                        hint={t(
                            "Needed for every change on this page.",
                            "এই পাতার যেকোনো পরিবর্তনে লাগবে।",
                        )}
                        className="max-w-sm"
                    >
                        <input
                            type="password"
                            autoComplete="current-password"
                            className={fieldClass}
                            value={password}
                            onChange={(event) =>
                                setPassword(event.target.value)
                            }
                        />
                    </Field>
                    <div className="mt-4 flex flex-wrap gap-2">
                        <Button
                            type="button"
                            disabled={busy || !password}
                            onClick={() => setLock(!locked)}
                        >
                            {locked
                                ? t("Turn the lock off", "লক বন্ধ করুন")
                                : t(
                                      "Lock with password",
                                      "পাসওয়ার্ড দিয়ে লক করুন",
                                  )}
                        </Button>
                    </div>
                </Panel>
            </div>
        </AppLayout>
    );
}
