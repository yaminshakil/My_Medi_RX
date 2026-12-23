// Components
import { useText } from "@/lib/bilingual";
import { Head, useForm } from "@inertiajs/react";
import { LoaderCircle } from "lucide-react";
import { FormEventHandler } from "react";

import TextLink from "@/Components/text-link";
import { Button } from "@/Components/ui/button";
import AuthLayout from "@/Layouts/auth-layout";

export default function VerifyEmail({ status }: { status?: string }) {
    const { t } = useText();
    const { post, processing } = useForm({});

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        post(route("verification.send"));
    };

    return (
        <AuthLayout
            title={t("Verify email", "ইমেইল যাচাই")}
            description={t(
                "Please verify your email address by clicking on the link we just emailed to you.",
                "আমরা আপনার ইমেইলে একটি লিংক পাঠিয়েছি। সেটিতে চাপ দিয়ে ইমেইল যাচাই করুন।",
            )}
        >
            <Head title={t("Email verification", "ইমেইল যাচাই")} />

            {status === "verification-link-sent" && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">
                    {t(
                        "A new verification link has been sent to the email address you provided during registration.",
                        "আপনার ইমেইলে নতুন একটি লিংক পাঠানো হয়েছে।",
                    )}
                </div>
            )}

            <form onSubmit={submit} className="space-y-6 text-center">
                <Button disabled={processing} variant="secondary">
                    {processing && (
                        <LoaderCircle className="h-4 w-4 animate-spin" />
                    )}
                    {t("Resend verification email", "আবার লিংক পাঠান")}
                </Button>

                <TextLink
                    href={route("logout")}
                    method="post"
                    className="mx-auto block text-sm"
                >
                    {t("Log out", "লগ আউট")}
                </TextLink>
            </form>
        </AuthLayout>
    );
}
