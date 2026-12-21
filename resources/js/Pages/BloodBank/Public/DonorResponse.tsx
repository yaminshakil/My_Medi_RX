import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { Head } from "@inertiajs/react";
import { Droplet, Phone } from "lucide-react";

type Props = {
    recorded: boolean;
    response: "ask" | "accepted" | "declined";
    hospital: string | null;
    phone: string | null;
    bloodGroup: string;
    donor: string;
    links: { accepted: string; declined: string } | null;
};

/** Where a donor answers a blood request. No sign-in: the link itself is the proof. */
export default function DonorResponse({
    recorded,
    response,
    hospital,
    phone,
    bloodGroup,
    donor,
    links,
}: Props) {
    const { t } = useText();
    const place = hospital ?? t("The hospital", "হাসপাতাল");
    const asking = recorded && response === "ask";
    const heading = !recorded
        ? t("This request is closed", "এই অনুরোধ বন্ধ হয়ে গেছে")
        : asking
          ? t(`${bloodGroup} blood is needed`, `${bloodGroup} রক্ত প্রয়োজন`)
          : response === "accepted"
            ? t(`Thank you, ${donor}`, `ধন্যবাদ, ${donor}`)
            : t("Reply recorded", "উত্তর জানানো হয়েছে");
    const body = !recorded
        ? t(
              "It has been fulfilled, cancelled or has run out of time, so no reply is needed. Thank you for being ready to help.",
              "রক্ত পাওয়া গেছে, অনুরোধ বাতিল হয়েছে বা সময় শেষ, তাই উত্তরের দরকার নেই। সাহায্যে প্রস্তুত থাকার জন্য ধন্যবাদ।",
          )
        : asking
          ? t(
                `${place} is looking for a donor. If you say yes, the person who asked can see your name and phone number and call you.`,
                `${place} একজন রক্তদাতা খুঁজছে। হ্যাঁ বললে অনুরোধকারী আপনার নাম ও ফোন নম্বর দেখতে এবং কল করতে পারবেন।`,
            )
          : response === "accepted"
            ? t(
                  `${place} has been told you can donate. Please go there as soon as you can and ask for the blood bank.`,
                  `${place}কে জানানো হয়েছে যে আপনি রক্ত দিতে পারবেন। যত দ্রুত সম্ভব সেখানে গিয়ে ব্লাড ব্যাংকে যোগাযোগ করুন।`,
              )
            : t(
                  `${place} knows you cannot donate this time. Thank you for letting them know.`,
                  `${place}কে জানানো হয়েছে যে এবার আপনি রক্ত দিতে পারছেন না। জানানোর জন্য ধন্যবাদ।`,
              );

    return (
        <div className="flex min-h-screen items-center justify-center bg-background px-4">
            <Head title={t("Blood request", "রক্তের অনুরোধ")} />
            <main className="w-full max-w-md rounded-xl border border-sidebar-border/70 bg-card p-8">
                <Droplet
                    className="size-8 text-rose-700 dark:text-rose-400"
                    aria-hidden="true"
                />
                <h1 className="mt-4 text-xl font-semibold text-foreground">
                    {heading}
                </h1>
                <p className="mt-3 text-sm leading-6 text-muted-foreground">
                    {body}
                </p>
                {asking && links && (
                    <div className="mt-6 grid gap-2">
                        <Button asChild size="lg">
                            <a href={links.accepted}>
                                {t(
                                    "Yes, I can donate",
                                    "হ্যাঁ, রক্ত দিতে পারব",
                                )}
                            </a>
                        </Button>
                        <Button asChild size="lg" variant="outline">
                            <a href={links.declined}>
                                {t("Not this time", "এবার পারব না")}
                            </a>
                        </Button>
                    </div>
                )}
                {phone && recorded && response !== "declined" && (
                    <Button asChild variant="outline" className="mt-2 w-full">
                        <a href={`tel:${phone}`}>
                            <Phone className="size-4" aria-hidden="true" />
                            {t("Call the hospital", "হাসপাতালে কল করুন")}
                        </a>
                    </Button>
                )}
            </main>
        </div>
    );
}
