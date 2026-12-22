import InputError from "@/Components/input-error";
import PasswordRequirements from "@/Components/password-requirements";
import AppLayout from "@/Layouts/app-layout";
import SettingsLayout from "@/Layouts/settings/layout";
import { type BreadcrumbItem } from "@/types";
import { Transition } from "@headlessui/react";
import { Head, useForm } from "@inertiajs/react";
import { FormEventHandler, useRef } from "react";

import HeadingSmall from "@/Components/heading-small";
import { Button } from "@/Components/ui/button";
import { Input } from "@/Components/ui/input";
import { Label } from "@/Components/ui/label";
import { useText } from "@/lib/bilingual";

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: "Password settings",
        href: "/settings/password",
    },
];

export default function Password() {
    const { t } = useText();
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);

    const {
        data,
        setData,
        errors,
        put,
        reset,
        processing,
        recentlySuccessful,
    } = useForm({
        current_password: "",
        password: "",
        password_confirmation: "",
    });

    const updatePassword: FormEventHandler = (e) => {
        e.preventDefault();

        put(route("password.update"), {
            preserveScroll: true,
            onSuccess: () => reset(),
            onError: (errors) => {
                if (errors.password) {
                    reset("password", "password_confirmation");
                    passwordInput.current?.focus();
                }

                if (errors.current_password) {
                    reset("current_password");
                    currentPasswordInput.current?.focus();
                }
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t("Password settings", "পাসওয়ার্ড সেটিংস")} />

            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall
                        title={t("Update password", "পাসওয়ার্ড বদলান")}
                        description={t(
                            "Ensure your account is using a long, random password to stay secure",
                            "অ্যাকাউন্ট নিরাপদ রাখতে লম্বা ও কঠিন পাসওয়ার্ড দিন",
                        )}
                    />

                    <form onSubmit={updatePassword} className="space-y-6">
                        <div className="grid gap-2">
                            <Label htmlFor="current_password">
                                {t("Current password", "এখনকার পাসওয়ার্ড")}
                            </Label>

                            <Input
                                id="current_password"
                                ref={currentPasswordInput}
                                value={data.current_password}
                                onChange={(e) =>
                                    setData("current_password", e.target.value)
                                }
                                type="password"
                                className="mt-1 block w-full"
                                autoComplete="current-password"
                                placeholder={t(
                                    "Current password",
                                    "এখনকার পাসওয়ার্ড",
                                )}
                            />

                            <InputError message={errors.current_password} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password">
                                {t("New password", "নতুন পাসওয়ার্ড")}
                            </Label>

                            <Input
                                id="password"
                                ref={passwordInput}
                                value={data.password}
                                onChange={(e) =>
                                    setData("password", e.target.value)
                                }
                                type="password"
                                className="mt-1 block w-full"
                                autoComplete="new-password"
                                placeholder={t(
                                    "New password",
                                    "নতুন পাসওয়ার্ড",
                                )}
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
                                {t("Confirm password", "আবার পাসওয়ার্ড")}
                            </Label>

                            <Input
                                id="password_confirmation"
                                value={data.password_confirmation}
                                onChange={(e) =>
                                    setData(
                                        "password_confirmation",
                                        e.target.value,
                                    )
                                }
                                type="password"
                                className="mt-1 block w-full"
                                autoComplete="new-password"
                                placeholder={t(
                                    "Confirm password",
                                    "আবার পাসওয়ার্ড",
                                )}
                            />

                            <InputError
                                message={errors.password_confirmation}
                            />
                        </div>

                        <div className="flex items-center gap-4">
                            <Button disabled={processing}>
                                {t("Save password", "পাসওয়ার্ড সংরক্ষণ")}
                            </Button>

                            <Transition
                                show={recentlySuccessful}
                                enter="transition ease-in-out"
                                enterFrom="opacity-0"
                                leave="transition ease-in-out"
                                leaveTo="opacity-0"
                            >
                                <p className="text-sm text-neutral-600">
                                    {t("Saved", "সংরক্ষণ হয়েছে")}
                                </p>
                            </Transition>
                        </div>
                    </form>
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
