import { Head, useForm } from "@inertiajs/react";
import { Select } from "antd";
import { Eye, EyeOff, LoaderCircle } from "lucide-react";
import { FormEventHandler, useState } from "react";

import InputError from "@/Components/input-error";
import PasswordRequirements from "@/Components/password-requirements";
import TextLink from "@/Components/text-link";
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

/** Same clean-up the server does: " a 12345 " becomes "A-12345". */
function formatBmdc(value: string): string {
    const match = value.trim().match(/^([AaBb])\s*-?\s*(\d+)$/);

    return match ? `${match[1].toUpperCase()}-${match[2]}` : value.trim();
}

export default function Register({ roles }: Props) {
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
            aria-label={showPassword ? "Hide password" : "Show password"}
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
            <Head title="Register" />
            <Card className="w-full max-w-sm bg-[var(--base-color)]">
                <CardHeader>
                    <CardTitle className="text-center text-white">
                        Create an account
                    </CardTitle>
                    <CardDescription className="text-center text-white">
                        See your growth and get consulting support!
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
                                    First name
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
                                    placeholder="First name"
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
                                    Last name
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
                                    placeholder="Last name"
                                    aria-invalid={!!errors.last_name}
                                />
                                <InputError
                                    message={errors.last_name}
                                    className={errorClass}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email" className="text-white">
                                    Email address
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
                                    We will send a link to this address to
                                    confirm it is yours.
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
                                    Account type
                                </Label>
                                <Select
                                    id="registration_type"
                                    placeholder="Choose your account type"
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
                                    options={roles}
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
                                        BMDC registration number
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
                                        placeholder="e.g. A-12345"
                                        aria-invalid={!!errors.bmdc_number}
                                        aria-describedby="bmdc_hint"
                                    />
                                    <p id="bmdc_hint" className={hintClass}>
                                        Enter the number on your Bangladesh
                                        Medical &amp; Dental Council
                                        certificate: <strong>A-</strong>{" "}
                                        followed by digits for doctors (e.g.
                                        A-12345), <strong>B-</strong> for
                                        dentists (e.g. B-1234). We use it to
                                        verify your account.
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
                                    Password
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
                                        placeholder="Create a password"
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
                                    Confirm password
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
                                        placeholder="Enter the password again"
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
                                Create account
                            </Button>
                        </div>

                        <div className="text-center text-sm text-white">
                            Already have an account?{" "}
                            <TextLink
                                href={route("login")}
                                className="text-white"
                            >
                                Log in
                            </TextLink>
                        </div>
                    </form>
                </CardContent>
            </Card>
        </AuthLayout>
    );
}
