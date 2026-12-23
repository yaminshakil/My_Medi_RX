// Components
import { useText } from "@/lib/bilingual";
import { Head, useForm } from "@inertiajs/react";
import { LoaderCircle } from "lucide-react";
import { FormEventHandler } from "react";

import InputError from "@/Components/input-error";
import TextLink from "@/Components/text-link";
import { Button } from "@/Components/ui/button";
import { Input } from "@/Components/ui/input";
import { Label } from "@/Components/ui/label";
import AuthLayout from "@/Layouts/auth-layout";

export default function ForgotPassword({ status }: { status?: string }) {
    const { t } = useText();
    const { data, setData, post, processing, errors } = useForm<
        Required<{ email: string }>
    >({
        email: "",
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        post(route("password.email"));
    };

    return (
        <AuthLayout
            title={t("Forgot password", "পাসওয়ার্ড ভুলে গেছেন")}
            description={t(
                "Enter your email to receive a password reset link",
                "ইমেইল দিন, পাসওয়ার্ড বদলানোর লিংক পাঠানো হবে",
            )}
        >
            <Head title={t("Forgot password", "পাসওয়ার্ড ভুলে গেছেন")} />

            {status && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">
                    {status}
                </div>
            )}

            <div className="space-y-6">
                <form onSubmit={submit}>
                    <div className="grid gap-2">
                        <Label htmlFor="email">
                            {t("Email address", "ইমেইল")}
                        </Label>
                        <Input
                            id="email"
                            type="email"
                            name="email"
                            autoComplete="off"
                            value={data.email}
                            autoFocus
                            onChange={(e) => setData("email", e.target.value)}
                            placeholder="email@example.com"
                        />

                        <InputError message={errors.email} />
                    </div>

                    <div className="my-6 flex items-center justify-start">
                        <Button className="w-full" disabled={processing}>
                            {processing && (
                                <LoaderCircle className="h-4 w-4 animate-spin" />
                            )}
                            {t("Email password reset link", "লিংক পাঠান")}
                        </Button>
                    </div>
                </form>

                <div className="space-x-1 text-center text-sm text-muted-foreground">
                    <span>{t("Or, return to", "অথবা ফিরে যান:")}</span>
                    <TextLink href={route("login")}>
                        {t("log in", "লগইন")}
                    </TextLink>
                </div>
            </div>
        </AuthLayout>
    );
}
