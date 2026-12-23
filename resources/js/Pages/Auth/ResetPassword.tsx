import { useText } from "@/lib/bilingual";
import { Head, useForm } from "@inertiajs/react";
import { LoaderCircle } from "lucide-react";
import { FormEventHandler } from "react";

import InputError from "@/Components/input-error";
import PasswordRequirements from "@/Components/password-requirements";
import { Button } from "@/Components/ui/button";
import { Input } from "@/Components/ui/input";
import { Label } from "@/Components/ui/label";
import AuthLayout from "@/Layouts/auth-layout";

interface ResetPasswordProps {
    token: string;
    email: string;
}

type ResetPasswordForm = {
    token: string;
    email: string;
    password: string;
    password_confirmation: string;
};

export default function ResetPassword({ token, email }: ResetPasswordProps) {
    const { t } = useText();
    const { data, setData, post, processing, errors, reset } = useForm<
        Required<ResetPasswordForm>
    >({
        token: token,
        email: email,
        password: "",
        password_confirmation: "",
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route("password.store"), {
            onFinish: () => reset("password", "password_confirmation"),
        });
    };

    return (
        <AuthLayout
            title={t("Reset password", "পাসওয়ার্ড বদলান")}
            description={t(
                "Please enter your new password below",
                "নিচে নতুন পাসওয়ার্ড দিন",
            )}
        >
            <Head title={t("Reset password", "পাসওয়ার্ড বদলান")} />

            <form role="form" onSubmit={submit}>
                <div className="grid gap-6">
                    <div className="grid gap-2">
                        <Label htmlFor="email">{t("Email", "ইমেইল")}</Label>
                        <Input
                            id="email"
                            type="email"
                            name="email"
                            autoComplete="email"
                            value={data.email}
                            className="mt-1 block w-full"
                            readOnly
                            onChange={(e) => setData("email", e.target.value)}
                        />
                        <InputError message={errors.email} className="mt-2" />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="password">
                            {t("Password", "পাসওয়ার্ড")}
                        </Label>
                        <Input
                            id="password"
                            type="password"
                            name="password"
                            autoComplete="new-password"
                            value={data.password}
                            className="mt-1 block w-full"
                            autoFocus
                            onChange={(e) =>
                                setData("password", e.target.value)
                            }
                            placeholder={t("New password", "নতুন পাসওয়ার্ড")}
                            aria-invalid={!!errors.password}
                            aria-describedby="password_rules"
                        />
                        <PasswordRequirements
                            id="password_rules"
                            password={data.password}
                            confirmation={data.password_confirmation}
                        />
                        <InputError message={errors.password} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="password_confirmation">
                            {t("Confirm password", "পাসওয়ার্ড আবার দিন")}
                        </Label>
                        <Input
                            id="password_confirmation"
                            type="password"
                            name="password_confirmation"
                            autoComplete="new-password"
                            value={data.password_confirmation}
                            className="mt-1 block w-full"
                            onChange={(e) =>
                                setData("password_confirmation", e.target.value)
                            }
                            placeholder={t(
                                "Confirm password",
                                "পাসওয়ার্ড আবার দিন",
                            )}
                        />
                        <InputError
                            message={errors.password_confirmation}
                            className="mt-2"
                        />
                    </div>

                    <Button
                        type="submit"
                        className="mt-4 w-full"
                        disabled={processing}
                    >
                        {processing && (
                            <LoaderCircle className="h-4 w-4 animate-spin" />
                        )}
                        {t("Reset password", "পাসওয়ার্ড বদলান")}
                    </Button>
                </div>
            </form>
        </AuthLayout>
    );
}
