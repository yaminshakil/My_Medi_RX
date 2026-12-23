import { useText } from "@/lib/bilingual";
import { Head, useForm } from "@inertiajs/react";
import { Select } from "antd";
import { Eye, EyeOff, LoaderCircle } from "lucide-react";
import { FormEventHandler, useState } from "react";

import InputError from "@/Components/input-error";
import { formatBmdc } from "@/Components/bmdc-number-field";
import PasswordRequirements from "@/Components/password-requirements";
import TextLink from "@/Components/text-link";
import { useWord } from "@/lib/words";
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

type RegisterForm = {
    first_name: string;
    last_name: string;
    email: string;
    password: string;
    password_confirmation: string;
    registration_type: string;
    bmdc_number: string;
};

interface RoleOption {
    value: string;
    label: string;
}

interface Props {
    roles: RoleOption[];
}

/** Errors on the dark card: a light box keeps the red text readable. */
const errorClass =
    "rounded-md bg-red-50 px-2.5 py-1.5 text-red-700 dark:bg-red-950/80 dark:text-red-200";
const hintClass = "text-xs text-white/75";

export default function Register({ roles }: Props) {
    const { t } = useText();
    const word = useWord();
    const [showPassword, setShowPassword] = useState(false);

    const { data, setData, post, processing, errors, reset } = useForm<
        Required<RegisterForm>
    >({
        first_name: "",
        last_name: "",
        email: "",
        password: "",
        password_confirmation: "",
        registration_type: "",
        bmdc_number: "",
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route("register"), {
            onFinish: () => reset("password", "password_confirmation"),
        });
    };

    const passwordToggle = (
        <button
            type="button"
            onClick={() => setShowPassword((shown) => !shown)}
            aria-label={
                showPassword
                    ? t("Hide password", "পাসওয়ার্ড লুকান")
                    : t("Show password", "পাসওয়ার্ড দেখুন")
            }
            className="absolute right-3 rounded-md p-1 text-gray-400 transition-colors hover:text-gray-600 focus:outline-none dark:hover:text-gray-200"
        >
            {showPassword ? (
                <EyeOff className="h-5 w-5" />
            ) : (
                <Eye className="h-5 w-5" />
            )}
        </button>
    );

    return (
        <AuthLayout title="" description="">
            <Head title={t("Register", "নিবন্ধন")} />
            <Card className="w-full max-w-sm bg-[var(--base-color)]">
                <CardHeader>
                    <CardTitle className="text-center text-white">
                        {t("Create an account", "অ্যাকাউন্ট খুলুন")}
                    </CardTitle>
                    <CardDescription className="text-center text-white">
                        {t(
                            "See your growth and get consulting support!",
                            "আপনার স্বাস্থ্যের সব তথ্য এক জায়গায়।",
                        )}
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <form
                        role="form"
                        className="flex flex-col gap-6"
                        onSubmit={submit}
                        noValidate
                    >
                        <div className="grid gap-5">
                            <div className="grid gap-2">
                                <Label
                                    htmlFor="first_name"
                                    className="text-white"
                                >
                                    {t("First name", "নামের প্রথম অংশ")}
                                </Label>
                                <Input
                                    id="first_name"
                                    type="text"
                                    required
                                    autoFocus
                                    autoComplete="given-name"
                                    value={data.first_name}
                                    onChange={(e) =>
                                        setData("first_name", e.target.value)
                                    }
                                    disabled={processing}
                                    placeholder={t(
                                        "First name",
                                        "নামের প্রথম অংশ",
                                    )}
                                    aria-invalid={!!errors.first_name}
                                />
                                <InputError
                                    message={errors.first_name}
                                    className={errorClass}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label
                                    htmlFor="last_name"
                                    className="text-white"
                                >
                                    {t("Last name", "নামের শেষ অংশ")}
                                </Label>
                                <Input
                                    id="last_name"
                                    type="text"
                                    required
                                    autoComplete="family-name"
                                    value={data.last_name}
                                    onChange={(e) =>
                                        setData("last_name", e.target.value)
                                    }
                                    disabled={processing}
                                    placeholder={t(
                                        "Last name",
                                        "নামের শেষ অংশ",
                                    )}
                                    aria-invalid={!!errors.last_name}
                                />
                                <InputError
                                    message={errors.last_name}
                                    className={errorClass}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email" className="text-white">
                                    {t("Email address", "ইমেইল")}
                                </Label>
                                <Input
                                    id="email"
                                    type="email"
                                    required
                                    autoComplete="email"
                                    value={data.email}
                                    onChange={(e) =>
                                        setData("email", e.target.value)
                                    }
                                    disabled={processing}
                                    placeholder="name@example.com"
                                    aria-invalid={!!errors.email}
                                    aria-describedby="email_hint"
                                />
                                <p id="email_hint" className={hintClass}>
                                    {t(
                                        "We will send a link to this address to confirm it is yours.",
                                        "ইমেইলটি আপনার কি না নিশ্চিত হতে একটি লিংক পাঠানো হবে।",
                                    )}
                                </p>
                                <InputError
                                    message={errors.email}
                                    className={errorClass}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label
                                    htmlFor="registration_type"
                                    className="text-white"
                                >
                                    {t("Account type", "অ্যাকাউন্টের ধরন")}
                                </Label>
                                <Select
                                    id="registration_type"
                                    placeholder={t(
                                        "Choose your account type",
                                        "অ্যাকাউন্টের ধরন বাছুন",
                                    )}
                                    showSearch
                                    optionFilterProp="label"
                                    value={data.registration_type || undefined}
                                    onChange={(value) =>
                                        setData("registration_type", value)
                                    }
                                    status={
                                        errors.registration_type
                                            ? "error"
                                            : undefined
                                    }
                                    className="basic-single m-0 !h-[36px] w-full rounded-md disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50"
                                    options={roles.map((role) => ({
                                        ...role,
                                        label: word(role.label),
                                    }))}
                                    disabled={processing}
                                />
                                <InputError
                                    message={errors.registration_type}
                                    className={errorClass}
                                />
                            </div>

                            {data.registration_type === "Doctor" && (
                                <div className="grid gap-2">
                                    <Label
                                        htmlFor="bmdc_number"
                                        className="text-white"
                                    >
                                        {t(
                                            "BMDC registration number",
                                            "BMDC নিবন্ধন নম্বর",
                                        )}
                                        <span
                                            className="ml-1 text-red-300"
                                            aria-hidden
                                        >
                                            *
                                        </span>
                                    </Label>
                                    <Input
                                        id="bmdc_number"
                                        type="text"
                                        required
                                        autoComplete="off"
                                        value={data.bmdc_number}
                                        onChange={(e) =>
                                            setData(
                                                "bmdc_number",
                                                e.target.value,
                                            )
                                        }
                                        onBlur={(e) =>
                                            setData(
                                                "bmdc_number",
                                                formatBmdc(e.target.value),
                                            )
                                        }
                                        disabled={processing}
                                        placeholder={t(
                                            "e.g. A-12345",
                                            "যেমন A-12345",
                                        )}
                                        aria-invalid={!!errors.bmdc_number}
                                        aria-describedby="bmdc_hint"
                                    />
                                    <p id="bmdc_hint" className={hintClass}>
                                        {t(
                                            "Enter the number on your Bangladesh Medical & Dental Council certificate: A- followed by digits for doctors (e.g. A-12345), B- for dentists (e.g. B-1234). We use it to verify your account.",
                                            "BMDC সনদে লেখা নম্বরটি দিন: ডাক্তারদের A- এর পরে সংখ্যা (যেমন A-12345), ডেন্টিস্টদের B- (যেমন B-1234)। এটি দিয়ে আপনার অ্যাকাউন্ট যাচাই করা হয়।",
                                        )}
                                    </p>
                                    <InputError
                                        message={errors.bmdc_number}
                                        className={errorClass}
                                    />
                                </div>
                            )}

                            <div className="grid gap-2">
                                <Label
                                    htmlFor="password"
                                    className="text-white"
                                >
                                    {t("Password", "পাসওয়ার্ড")}
                                </Label>
                                <div className="relative flex items-center">
                                    <Input
                                        id="password"
                                        type={
                                            showPassword ? "text" : "password"
                                        }
                                        required
                                        autoComplete="new-password"
                                        value={data.password}
                                        onChange={(e) =>
                                            setData("password", e.target.value)
                                        }
                                        disabled={processing}
                                        placeholder={t(
                                            "Create a password",
                                            "একটি পাসওয়ার্ড দিন",
                                        )}
                                        className="pr-10"
                                        aria-invalid={!!errors.password}
                                        aria-describedby="password_rules"
                                    />
                                    {passwordToggle}
                                </div>
                                <PasswordRequirements
                                    id="password_rules"
                                    password={data.password}
                                    confirmation={data.password_confirmation}
                                    tone="onDark"
                                />
                                <InputError
                                    message={errors.password}
                                    className={errorClass}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label
                                    htmlFor="password_confirmation"
                                    className="text-white"
                                >
                                    {t(
                                        "Confirm password",
                                        "পাসওয়ার্ড আবার দিন",
                                    )}
                                </Label>
                                <div className="relative flex items-center">
                                    <Input
                                        id="password_confirmation"
                                        type={
                                            showPassword ? "text" : "password"
                                        }
                                        required
                                        autoComplete="new-password"
                                        value={data.password_confirmation}
                                        onChange={(e) =>
                                            setData(
                                                "password_confirmation",
                                                e.target.value,
                                            )
                                        }
                                        disabled={processing}
                                        placeholder={t(
                                            "Enter the password again",
                                            "একই পাসওয়ার্ড আবার লিখুন",
                                        )}
                                        className="pr-10"
                                        aria-invalid={
                                            !!errors.password_confirmation
                                        }
                                    />
                                    {passwordToggle}
                                </div>
                                <InputError
                                    message={errors.password_confirmation}
                                    className={errorClass}
                                />
                            </div>

                            <Button
                                type="submit"
                                className="mt-2 w-full cursor-pointer text-white"
                                disabled={processing}
                            >
                                {processing && (
                                    <LoaderCircle className="h-4 w-4 animate-spin" />
                                )}
                                {t("Create account", "অ্যাকাউন্ট খুলুন")}
                            </Button>
                        </div>

                        <div className="text-center text-sm text-white">
                            {t("Already have an account?", "অ্যাকাউন্ট আছে?")}{" "}
                            <TextLink
                                href={route("login")}
                                className="text-white"
                            >
                                {t("Log in", "লগইন")}
                            </TextLink>
                        </div>
                    </form>
                </CardContent>
            </Card>
        </AuthLayout>
    );
}
