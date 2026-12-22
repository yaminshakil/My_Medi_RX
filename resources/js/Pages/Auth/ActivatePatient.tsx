import InputError from "@/Components/input-error";
import PasswordRequirements from "@/Components/password-requirements";
import { Button } from "@/Components/ui/button";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/Components/ui/card";
import { Input } from "@/Components/ui/input";
import { Label } from "@/Components/ui/label";
import AuthLayout from "@/Layouts/auth-layout";
import { useText } from "@/lib/bilingual";
import { Head, useForm } from "@inertiajs/react";
import { type FormEvent } from "react";

type Props = {
    name: string;
    number: string;
    email: string | null;
    mode: "create" | "link" | "other";
    /** The signed link itself: posting anywhere else would lose the signature. */
    action: string;
};

export default function ActivatePatient({
    name,
    number,
    email,
    mode,
    action,
}: Props) {
    const { t } = useText();
    const { data, setData, post, processing, errors } = useForm({
        email: email ?? "",
        password: "",
        password_confirmation: "",
    });
    const accountError = (errors as Record<string, string>).account;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        post(action);
    };

    return (
        <AuthLayout title="" description="">
            <Head title={t("Open your account", "আপনার অ্যাকাউন্ট খুলুন")} />
            <Card className="w-full max-w-sm">
                <CardHeader>
                    <CardTitle>
                        {t("Open your account", "আপনার অ্যাকাউন্ট খুলুন")}
                    </CardTitle>
                    <CardDescription>
                        {name} · {number}
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {mode === "other" ? (
                        <p className="text-sm">
                            {t(
                                "Someone else is signed in on this device. Sign out first, or open this link on the patient's phone.",
                                "এই ডিভাইসে অন্য কেউ সাইন ইন করা আছে। আগে সাইন আউট করুন, অথবা রোগীর ফোনে লিংকটি খুলুন।",
                            )}
                        </p>
                    ) : (
                        <form onSubmit={submit} className="grid gap-4">
                            {mode === "link" ? (
                                <p className="text-sm">
                                    {t(
                                        "You are signed in. Add this patient record to your account?",
                                        "আপনি সাইন ইন করা আছেন। এই রোগীর তথ্য আপনার অ্যাকাউন্টে যোগ করবেন?",
                                    )}
                                </p>
                            ) : (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="email">
                                            {t("Email address", "ইমেইল ঠিকানা")}
                                        </Label>
                                        <Input
                                            id="email"
                                            type="email"
                                            required
                                            autoComplete="email"
                                            value={data.email}
                                            onChange={(event) =>
                                                setData(
                                                    "email",
                                                    event.target.value,
                                                )
                                            }
                                        />
                                        <InputError message={errors.email} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="password">
                                            {t(
                                                "New password",
                                                "নতুন পাসওয়ার্ড",
                                            )}
                                        </Label>
                                        <Input
                                            type="password"
                                            id="password"
                                            required
                                            autoComplete="new-password"
                                            value={data.password}
                                            onChange={(event) =>
                                                setData(
                                                    "password",
                                                    event.target.value,
                                                )
                                            }
                                        />
                                        <PasswordRequirements
                                            password={data.password}
                                        />
                                        <InputError message={errors.password} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="password_confirmation">
                                            {t(
                                                "Password again",
                                                "আবার পাসওয়ার্ড",
                                            )}
                                        </Label>
                                        <Input
                                            type="password"
                                            id="password_confirmation"
                                            required
                                            autoComplete="new-password"
                                            value={data.password_confirmation}
                                            onChange={(event) =>
                                                setData(
                                                    "password_confirmation",
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </div>
                                </>
                            )}
                            <InputError message={accountError} />
                            <Button type="submit" disabled={processing}>
                                {mode === "link"
                                    ? t("Add to my account", "যোগ করুন")
                                    : t("Open account", "অ্যাকাউন্ট খুলুন")}
                            </Button>
                        </form>
                    )}
                </CardContent>
            </Card>
        </AuthLayout>
    );
}
