import { Head, useForm } from "@inertiajs/react";
import { LoaderCircle } from "lucide-react";
import { FormEventHandler } from "react";

import InputError from "@/Components/input-error";
import QuickSignIn from "@/Components/quick-sign-in";
import TextLink from "@/Components/text-link";
import { Button } from "@/Components/ui/button";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/Components/ui/card";
import { Checkbox } from "@/Components/ui/checkbox";
import { Input } from "@/Components/ui/input";
import { Label } from "@/Components/ui/label";
import AuthLayout from "@/Layouts/auth-layout";
import { useText } from "@/lib/bilingual";
import { Eye, EyeOff } from "lucide-react";
import { useState } from "react";

type LoginForm = {
    email: string;
    password: string;
    remember: boolean;
};

interface LoginProps {
    status?: string;
    canResetPassword: boolean;
}

/** Errors on the dark card: a light box keeps the red text readable. */
const errorClass =
    "rounded-md bg-red-50 px-2.5 py-1.5 text-red-700 dark:bg-red-950/80 dark:text-red-200";

export default function Login({ status, canResetPassword }: LoginProps) {
    const { t } = useText();
    const [showPassword, setShowPassword] = useState(false);
    const {
        data,
        setData,
        post,
        processing,
        errors,
        reset,
        setError,
        clearErrors,
    } = useForm<Required<LoginForm>>({
        email: "",
        password: "",
        remember: false,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route("login"), {
            onFinish: () => reset("password"),
        });
    };

    const togglePasswordVisibility = () => {
        setShowPassword((prev) => !prev);
    };

    return (
        <AuthLayout title="" description="">
            <Head title={t("Log in", "লগ ইন")} />
            <Card className="w-full max-w-sm bg-[var(--base-color)]">
                <CardHeader>
                    <CardTitle className="text-center text-white">
                        {t(
                            "Login to your account",
                            "আপনার অ্যাকাউন্টে লগ ইন করুন",
                        )}
                    </CardTitle>
                    <CardDescription className="text-center text-white">
                        {t(
                            "Welcome, please sign in to your dashboard",
                            "স্বাগতম, ড্যাশবোর্ডে যেতে সাইন ইন করুন",
                        )}
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <form className="flex flex-col gap-6" onSubmit={submit}>
                        <div className="grid gap-6">
                            <div className="grid gap-2">
                                <Label htmlFor="email" className="text-white">
                                    {t(
                                        "Email or mobile number",
                                        "ইমেইল বা মোবাইল নম্বর",
                                    )}
                                </Label>
                                <Input
                                    id="email"
                                    type="text"
                                    required
                                    autoFocus
                                    tabIndex={1}
                                    autoComplete="username"
                                    value={data.email}
                                    onChange={(e) => {
                                        setData("email", e.target.value);
                                        clearErrors("email");
                                    }}
                                    placeholder={t(
                                        "name@example.com or 01712345678",
                                        "name@example.com বা 01712345678",
                                    )}
                                    aria-invalid={!!errors.email}
                                />
                                <InputError
                                    message={errors.email}
                                    className={errorClass}
                                />
                            </div>

                            <div className="grid gap-2">
                                <div className="flex items-center">
                                    <Label
                                        htmlFor="password"
                                        className="text-white"
                                    >
                                        {t("Password", "পাসওয়ার্ড")}
                                    </Label>
                                    {canResetPassword && (
                                        <TextLink
                                            href={route("password.request")}
                                            className="ml-auto text-sm text-white"
                                            tabIndex={5}
                                        >
                                            {t(
                                                "Forgot password?",
                                                "পাসওয়ার্ড ভুলে গেছেন?",
                                            )}
                                        </TextLink>
                                    )}
                                </div>
                                <div className="relative flex items-center">
                                    <Input
                                        id="password"
                                        type={
                                            showPassword ? "text" : "password"
                                        }
                                        required
                                        tabIndex={2}
                                        autoComplete="current-password"
                                        value={data.password}
                                        onChange={(e) =>
                                            setData("password", e.target.value)
                                        }
                                        placeholder={t(
                                            "Password",
                                            "পাসওয়ার্ড",
                                        )}
                                        className="pr-10"
                                        aria-invalid={!!errors.password}
                                    />
                                    {/* Right Toggle Button (Eye / EyeOff) */}
                                    <button
                                        type="button"
                                        onClick={togglePasswordVisibility}
                                        aria-label={
                                            showPassword
                                                ? t(
                                                      "Hide password",
                                                      "পাসওয়ার্ড লুকান",
                                                  )
                                                : t(
                                                      "Show password",
                                                      "পাসওয়ার্ড দেখান",
                                                  )
                                        }
                                        className="absolute right-3 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 transition-colors focus:outline-none p-1 rounded-md"
                                    >
                                        {showPassword ? (
                                            <EyeOff className="w-5 h-5" />
                                        ) : (
                                            <Eye className="w-5 h-5" />
                                        )}
                                    </button>
                                </div>
                                <InputError
                                    message={errors.password}
                                    className={errorClass}
                                />
                            </div>

                            <div className="flex items-center space-x-3">
                                <Checkbox
                                    id="remember"
                                    name="remember"
                                    checked={data.remember}
                                    onClick={() =>
                                        setData("remember", !data.remember)
                                    }
                                    tabIndex={3}
                                />
                                <Label
                                    htmlFor="remember"
                                    className="text-white"
                                >
                                    {t("Remember me", "মনে রাখুন")}
                                </Label>
                            </div>

                            <Button
                                type="submit"
                                className="cursor-pointe mt-4 w-full text-white"
                                tabIndex={4}
                                disabled={processing}
                            >
                                {processing && (
                                    <LoaderCircle className="h-4 w-4 animate-spin" />
                                )}
                                {t("Log in", "লগ ইন")}
                            </Button>
                        </div>

                        <QuickSignIn
                            identity={data.email}
                            remember={data.remember}
                            onIdentityMissing={() => {
                                setError(
                                    "email",
                                    t(
                                        "Enter your email or mobile number first.",
                                        "আগে আপনার ইমেইল বা মোবাইল নম্বর লিখুন।",
                                    ),
                                );
                                document.getElementById("email")?.focus();
                            }}
                        />

                        <div className="text-center text-sm text-muted-foreground text-white">
                            {t("Don't have an account?", "অ্যাকাউন্ট নেই?")}{" "}
                            <TextLink
                                href={route("register")}
                                className="text-white"
                                tabIndex={5}
                            >
                                {t("Sign up", "নিবন্ধন করুন")}
                            </TextLink>
                        </div>
                    </form>
                </CardContent>
            </Card>
            {status && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">
                    {status}
                </div>
            )}
        </AuthLayout>
    );
}
