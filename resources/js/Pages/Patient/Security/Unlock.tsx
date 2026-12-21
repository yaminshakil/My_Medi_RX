import {
    Field,
    type Message,
    Notice,
    Panel,
    fieldClass,
} from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { unlock, wasCancelled } from "@/lib/passkey";
import { problem } from "@/lib/patient-api";
import { Head, router, useForm } from "@inertiajs/react";
import { Fingerprint, Lock } from "lucide-react";
import { type FormEvent, useState } from "react";

export default function Unlock({ hasDevice }: { hasDevice: boolean }) {
    const text = useText();
    const { t } = text;
    const { data, setData, post, processing, errors } = useForm({
        password: "",
    });
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState<Message>(null);

    const useDevice = async () => {
        setBusy(true);
        setMessage(null);

        try {
            router.visit(await unlock());
        } catch (error) {
            setBusy(false);
            setMessage({
                kind: "bad",
                text: wasCancelled(error)
                    ? t(
                          "Not unlocked. Try again, or use your password.",
                          "খোলা হয়নি। আবার চেষ্টা করুন, অথবা পাসওয়ার্ড দিন।",
                      )
                    : problem(
                          error,
                          text,
                          t(
                              "That did not work. Use your password instead.",
                              "কাজটি হয়নি। পাসওয়ার্ড ব্যবহার করুন।",
                          ),
                      ),
            });
        }
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        post("/patient/security/unlock");
    };

    const title = t("Unlock your health records", "স্বাস্থ্য রেকর্ড খুলুন");

    return (
        <AppLayout breadcrumbs={[{ title, href: "/patient/security/unlock" }]}>
            <Head title={title} />
            <div className="flex flex-1 items-start justify-center p-4 md:p-10">
                <Panel className="w-full max-w-md">
                    <Lock className="size-8 text-primary" aria-hidden="true" />
                    <h1 className="mt-3 text-xl font-semibold text-foreground">
                        {title}
                    </h1>
                    <p className="mt-1 mb-5 text-sm text-muted-foreground">
                        {t(
                            "You asked us to lock these pages.",
                            "আপনি এই পাতাগুলো লক করে রেখেছেন।",
                        )}
                    </p>
                    <Notice message={message} />
                    {hasDevice && (
                        <Button
                            type="button"
                            size="lg"
                            className="mt-3 mb-5 w-full"
                            disabled={busy}
                            onClick={useDevice}
                        >
                            <Fingerprint
                                className="size-5"
                                aria-hidden="true"
                            />
                            {t("Fingerprint or face", "আঙুলের ছাপ বা মুখ")}
                        </Button>
                    )}
                    <form onSubmit={submit} className="mt-2 grid gap-3">
                        <Field label={t("Password", "পাসওয়ার্ড")}>
                            <input
                                type="password"
                                autoComplete="current-password"
                                className={fieldClass}
                                value={data.password}
                                aria-invalid={Boolean(errors.password)}
                                onChange={(event) =>
                                    setData("password", event.target.value)
                                }
                                autoFocus={!hasDevice}
                                required
                            />
                            {errors.password && (
                                <span
                                    role="alert"
                                    className="text-sm font-normal text-destructive"
                                >
                                    {t(
                                        "The password is not correct.",
                                        "পাসওয়ার্ড সঠিক নয়।",
                                    )}
                                </span>
                            )}
                        </Field>
                        <Button
                            type="submit"
                            variant={hasDevice ? "outline" : "default"}
                            disabled={processing}
                        >
                            {t(
                                "Unlock with password",
                                "পাসওয়ার্ড দিয়ে খুলুন",
                            )}
                        </Button>
                    </form>
                </Panel>
            </div>
        </AppLayout>
    );
}
