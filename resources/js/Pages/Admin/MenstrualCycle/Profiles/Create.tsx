import { useText } from "@/lib/bilingual";
import { Head, Link } from "@inertiajs/react";
import AppLayout from "@/Layouts/app-layout";
import { Button } from "@/Components/ui/button";

export default function Create() {
    const { t } = useText();
    return (
        <AppLayout>
            <Head
                title={t(
                    "Create Menstrual Cycle Profile",
                    "মাসিক চক্রের প্রোফাইল তৈরি",
                )}
            />

            <div className="mx-auto w-full max-w-2xl space-y-5 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold">
                        {t(
                            "Create Menstrual Cycle Profile",
                            "মাসিক চক্রের প্রোফাইল তৈরি",
                        )}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {t(
                            "Profiles are created when a user first accesses menstrual cycle tracking.",
                            "কেউ প্রথমবার মাসিক চক্র ট্র্যাকিং খুললে প্রোফাইল নিজে থেকে তৈরি হয়।",
                        )}
                    </p>
                </div>

                <p className="rounded-md border p-4 text-sm">
                    {t(
                        "A profile is automatically created for an authenticated user by the cycle status API. Use the Profiles page to manage existing profiles.",
                        "আলাদা করে প্রোফাইল তৈরি করতে হয় না। তৈরি হওয়া প্রোফাইল দেখতে ও বদলাতে প্রোফাইল পাতায় যান।",
                    )}
                </p>

                <Button asChild variant="outline">
                    <Link href={route("admin.menstrual-cycle.profiles.index")}>
                        {t("Back to profiles", "প্রোফাইল তালিকায় ফিরুন")}
                    </Link>
                </Button>
            </div>
        </AppLayout>
    );
}
