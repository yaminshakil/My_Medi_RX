import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { Head, Link } from "@inertiajs/react";
import { Wrench } from "lucide-react";

export default function Maintenance({
    notice,
    signedIn,
}: {
    notice: {
        message: string | null;
        message_bn: string | null;
        until: string | null;
    };
    signedIn: boolean;
}) {
    const { t, isBangla, dateTime } = useText();
    const message = (isBangla && notice.message_bn) || notice.message;

    return (
        <main className="flex min-h-screen items-center justify-center bg-background p-6">
            <Head title={t("Maintenance", "রক্ষণাবেক্ষণ")} />
            <div className="w-full max-w-lg rounded-xl border bg-card p-8 text-center">
                <Wrench
                    className="mx-auto size-10 text-primary"
                    aria-hidden="true"
                />
                <h1 className="mt-4 text-2xl font-semibold text-foreground">
                    {t("We will be back soon", "আমরা শিগগিরই ফিরছি")}
                </h1>
                <p className="mt-3 whitespace-pre-line text-muted-foreground">
                    {message ||
                        t(
                            "MediRx is closed for a short time for maintenance. Please try again later.",
                            "রক্ষণাবেক্ষণের জন্য MediRx অল্প সময় বন্ধ আছে। কিছুক্ষণ পর আবার চেষ্টা করুন।",
                        )}
                </p>
                {notice.until && (
                    <p className="mt-4 font-medium text-foreground">
                        {t("Expected back: ", "ফিরতে পারি: ")}
                        {dateTime(notice.until)}
                    </p>
                )}
                <p className="mt-6 text-sm text-muted-foreground">
                    {t(
                        "In an emergency, call 999.",
                        "জরুরি প্রয়োজনে ৯৯৯ নম্বরে কল করুন।",
                    )}
                </p>
                <div className="mt-6 flex flex-wrap justify-center gap-2">
                    <Button onClick={() => window.location.reload()}>
                        {t("Try again", "আবার চেষ্টা করুন")}
                    </Button>
                    {signedIn ? (
                        <Button asChild variant="outline">
                            <Link href={route("logout")} method="post">
                                {t("Sign out", "সাইন আউট")}
                            </Link>
                        </Button>
                    ) : (
                        <Button asChild variant="outline">
                            <Link href={route("login")}>
                                {t("Staff sign-in", "স্টাফ সাইন-ইন")}
                            </Link>
                        </Button>
                    )}
                </div>
            </div>
        </main>
    );
}
