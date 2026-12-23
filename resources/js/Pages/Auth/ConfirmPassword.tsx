// Components
import { useText } from "@/lib/bilingual";
import { Head, useForm } from "@inertiajs/react";
import { LoaderCircle } from "lucide-react";
import { FormEventHandler } from "react";

import InputError from "@/Components/input-error";
import { Button } from "@/Components/ui/button";
import { Input } from "@/Components/ui/input";
import { Label } from "@/Components/ui/label";
import AuthLayout from "@/Layouts/auth-layout";

export default function ConfirmPassword() {
    const { t } = useText();
    const { data, setData, post, processing, errors, reset } = useForm<
        Required<{ password: string }>
    >({
        password: "",
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        post(route("password.confirm"), {
            onFinish: () => reset("password"),
        });
    };

    return (
        <AuthLayout
            title={t("Confirm your password", "পাসওয়ার্ড নিশ্চিত করুন")}
            description={t(
                "This is a secure area of the application. Please confirm your password before continuing.",
                "এটি সুরক্ষিত অংশ। এগোনোর আগে আপনার পাসওয়ার্ড দিন।",
            )}
        >
            <Head title={t("Confirm password", "পাসওয়ার্ড নিশ্চিত করুন")} />

            <form onSubmit={submit}>
                <div className="space-y-6">
                    <div className="grid gap-2">
                        <Label htmlFor="password">
                            {t("Password", "পাসওয়ার্ড")}
                        </Label>
                        <Input
                            id="password"
                            type="password"
                            name="password"
                            placeholder={t("Password", "পাসওয়ার্ড")}
                            autoComplete="current-password"
                            value={data.password}
                            autoFocus
                            onChange={(e) =>
                                setData("password", e.target.value)
                            }
                        />

                        <InputError message={errors.password} />
                    </div>

                    <div className="flex items-center">
                        <Button className="w-full" disabled={processing}>
                            {processing && (
                                <LoaderCircle className="h-4 w-4 animate-spin" />
                            )}
                            {t("Confirm password", "পাসওয়ার্ড নিশ্চিত করুন")}
                        </Button>
                    </div>
                </div>
            </form>
        </AuthLayout>
    );
}
