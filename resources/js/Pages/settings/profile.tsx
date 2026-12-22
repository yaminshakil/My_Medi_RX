import { type BreadcrumbItem, type SharedData } from "@/types";
import { Transition } from "@headlessui/react";
import { Head, Link, useForm, usePage } from "@inertiajs/react";
import { FormEventHandler } from "react";

import DeleteUser from "@/Components/delete-user";
import HeadingSmall from "@/Components/heading-small";
import InputError from "@/Components/input-error";
import { Button } from "@/Components/ui/button";
import { Input } from "@/Components/ui/input";
import { Label } from "@/Components/ui/label";
import AppLayout from "@/Layouts/app-layout";
import SettingsLayout from "@/Layouts/settings/layout";
import { useText } from "@/lib/bilingual";

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: "Profile settings",
        href: "/settings/profile",
    },
];

type ProfileForm = {
    first_name: string;
    last_name: string;
    email: string;
    mobile: string;
};

export default function Profile({
    mustVerifyEmail,
    status,
}: {
    mustVerifyEmail: boolean;
    status?: string;
}) {
    const { t } = useText();
    const { auth } = usePage<SharedData>().props;

    const { data, setData, patch, errors, processing, recentlySuccessful } =
        useForm<Required<ProfileForm>>({
            first_name: String(auth.user.first_name ?? ""),
            last_name: String(auth.user.last_name ?? ""),
            email: auth.user.email,
            mobile: String(auth.user.mobile ?? ""),
        });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        patch(route("profile.update"), {
            preserveScroll: true,
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t("Profile settings", "প্রোফাইল সেটিংস")} />

            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall
                        title={t("Profile information", "প্রোফাইলের তথ্য")}
                        description={t(
                            "Update your name, email address and mobile number",
                            "আপনার নাম, ইমেইল ও মোবাইল নম্বর বদলান",
                        )}
                    />

                    <form onSubmit={submit} className="space-y-6">
                        <div className="grid gap-2">
                            <Label htmlFor="first_name">
                                {t("First name", "নামের প্রথম অংশ")}
                            </Label>

                            <Input
                                id="first_name"
                                className="mt-1 block w-full"
                                value={data.first_name}
                                onChange={(e) =>
                                    setData("first_name", e.target.value)
                                }
                                required
                                autoComplete="given-name"
                                placeholder={t("First name", "নামের প্রথম অংশ")}
                            />

                            <InputError
                                className="mt-2"
                                message={errors.first_name}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="last_name">
                                {t("Last name", "নামের শেষ অংশ")}
                            </Label>

                            <Input
                                id="last_name"
                                className="mt-1 block w-full"
                                value={data.last_name}
                                onChange={(e) =>
                                    setData("last_name", e.target.value)
                                }
                                required
                                autoComplete="family-name"
                                placeholder={t("Last name", "নামের শেষ অংশ")}
                            />

                            <InputError
                                className="mt-2"
                                message={errors.last_name}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="email">
                                {t("Email address", "ইমেইল ঠিকানা")}
                            </Label>

                            <Input
                                id="email"
                                type="email"
                                className="mt-1 block w-full"
                                value={data.email}
                                onChange={(e) =>
                                    setData("email", e.target.value)
                                }
                                required
                                autoComplete="email"
                                placeholder={t("Email address", "ইমেইল ঠিকানা")}
                            />

                            <InputError
                                className="mt-2"
                                message={errors.email}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="mobile">
                                {t("Mobile number", "মোবাইল নম্বর")}
                            </Label>

                            <Input
                                id="mobile"
                                type="tel"
                                className="mt-1 block w-full"
                                value={data.mobile}
                                onChange={(e) =>
                                    setData("mobile", e.target.value)
                                }
                                autoComplete="tel"
                                placeholder="01712345678"
                            />
                            <p className="text-sm text-muted-foreground">
                                {t(
                                    "You can sign in with this number instead of your email.",
                                    "ইমেইলের বদলে এই নম্বর দিয়ে সাইন ইন করতে পারবেন।",
                                )}
                            </p>

                            <InputError
                                className="mt-2"
                                message={errors.mobile}
                            />
                        </div>

                        {mustVerifyEmail &&
                            auth.user.email_verified_at === null && (
                                <div>
                                    <p className="-mt-4 text-sm text-muted-foreground">
                                        {t(
                                            "Your email address is unverified.",
                                            "আপনার ইমেইল যাচাই হয়নি।",
                                        )}{" "}
                                        <Link
                                            href={route("verification.send")}
                                            method="post"
                                            as="button"
                                            className="text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! dark:decoration-neutral-500"
                                        >
                                            {t(
                                                "Click here to resend the verification email.",
                                                "যাচাইয়ের ইমেইল আবার পাঠাতে এখানে চাপুন।",
                                            )}
                                        </Link>
                                    </p>

                                    {status === "verification-link-sent" && (
                                        <div className="mt-2 text-sm font-medium text-green-600">
                                            {t(
                                                "A new verification link has been sent to your email address.",
                                                "আপনার ইমেইলে নতুন যাচাই লিংক পাঠানো হয়েছে।",
                                            )}
                                        </div>
                                    )}
                                </div>
                            )}

                        <div className="flex items-center gap-4">
                            <Button disabled={processing}>
                                {t("Save", "সংরক্ষণ করুন")}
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

                <DeleteUser />
            </SettingsLayout>
        </AppLayout>
    );
}
