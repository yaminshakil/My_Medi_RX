import { AdminPage, Problem, Tag, forInput } from "@/Components/admin/ui";
import { Field, Panel, fieldClass } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { useForm } from "@inertiajs/react";
import { Wrench } from "lucide-react";
import { useState } from "react";

type Status = {
    on: boolean;
    message: string | null;
    message_bn: string | null;
    until: string | null;
};

export default function Maintenance({ status }: { status: Status }) {
    const { t, dateTime } = useText();
    const [asking, setAsking] = useState(false);
    const form = useForm({
        message: status.message ?? "",
        message_bn: status.message_bn ?? "",
        until: forInput(status.until),
    });
    const save = (on: boolean) => {
        form.transform((data) => ({ ...data, on }));
        form.put(route("admin.maintenance.update"), {
            preserveScroll: true,
            onFinish: () => setAsking(false),
        });
    };

    return (
        <AdminPage
            icon={Wrench}
            title={t("Maintenance mode", "রক্ষণাবেক্ষণ মোড")}
            intro={t(
                "Close the website and the app for a while. Administrators and staff can still sign in and work.",
                "কিছু সময়ের জন্য ওয়েবসাইট ও অ্যাপ বন্ধ রাখুন। অ্যাডমিন ও স্টাফরা তখনও সাইন-ইন করে কাজ করতে পারবেন।",
            )}
            href={route("admin.maintenance.show")}
        >
            <Panel
                title={t("Site", "সাইট")}
                action={
                    <Tag tone={status.on ? "bad" : "good"}>
                        {status.on ? t("Closed", "বন্ধ") : t("Open", "চালু")}
                    </Tag>
                }
                hint={
                    status.on && status.until
                        ? t(
                              `Opens by itself: ${dateTime(status.until)}`,
                              `নিজে থেকে চালু হবে: ${dateTime(status.until)}`,
                          )
                        : undefined
                }
            >
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field
                        label={t("Notice in English", "ইংরেজি নোটিশ")}
                        hint={t(
                            "Leave empty for the usual text.",
                            "খালি রাখলে সাধারণ লেখা দেখাবে।",
                        )}
                    >
                        <textarea
                            rows={3}
                            maxLength={500}
                            className={fieldClass}
                            value={form.data.message}
                            onChange={(event) =>
                                form.setData("message", event.target.value)
                            }
                        />
                        <Problem>{form.errors.message}</Problem>
                    </Field>
                    <Field label={t("Notice in Bangla", "বাংলা নোটিশ")}>
                        <textarea
                            rows={3}
                            maxLength={500}
                            className={fieldClass}
                            value={form.data.message_bn}
                            onChange={(event) =>
                                form.setData("message_bn", event.target.value)
                            }
                        />
                        <Problem>{form.errors.message_bn}</Problem>
                    </Field>
                    <Field
                        label={t("Open again at", "আবার চালু হবে")}
                        hint={t(
                            "Optional. The site opens by itself at this time.",
                            "ঐচ্ছিক। এই সময়ে সাইট নিজে থেকে চালু হবে।",
                        )}
                    >
                        <input
                            type="datetime-local"
                            className={fieldClass}
                            value={form.data.until}
                            onChange={(event) =>
                                form.setData("until", event.target.value)
                            }
                        />
                        <Problem>{form.errors.until}</Problem>
                    </Field>
                </div>
                <div className="mt-6 flex flex-wrap items-center gap-2">
                    {status.on ? (
                        <>
                            <Button
                                disabled={form.processing}
                                onClick={() => save(false)}
                            >
                                {t("Open the site", "সাইট চালু করুন")}
                            </Button>
                            <Button
                                variant="outline"
                                disabled={form.processing}
                                onClick={() => save(true)}
                            >
                                {t("Save the notice", "নোটিশ সংরক্ষণ")}
                            </Button>
                        </>
                    ) : asking ? (
                        <>
                            <p className="w-full text-sm text-foreground">
                                {t(
                                    "Patients, doctors, hospitals and pharmacies will not be able to use MediRx.",
                                    "রোগী, ডাক্তার, হাসপাতাল ও ফার্মেসি কেউ MediRx ব্যবহার করতে পারবেন না।",
                                )}
                            </p>
                            <Button
                                variant="destructive"
                                disabled={form.processing}
                                onClick={() => save(true)}
                            >
                                {t("Yes, close it", "হ্যাঁ, বন্ধ করুন")}
                            </Button>
                            <Button
                                variant="outline"
                                onClick={() => setAsking(false)}
                            >
                                {t("Keep it open", "চালু থাকুক")}
                            </Button>
                        </>
                    ) : (
                        <Button
                            variant="destructive"
                            onClick={() => setAsking(true)}
                        >
                            {t("Close the site", "সাইট বন্ধ করুন")}
                        </Button>
                    )}
                </div>
            </Panel>
        </AdminPage>
    );
}
