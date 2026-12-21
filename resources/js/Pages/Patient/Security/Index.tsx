import {
    Empty,
    Field,
    type Message,
    Notice,
    PageIntro,
    Panel,
    fieldClass,
} from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { addDevice, hasDeviceLock, wasCancelled } from "@/lib/passkey";
import { problem } from "@/lib/patient-api";
import { Head, router } from "@inertiajs/react";
import { Fingerprint } from "lucide-react";
import { useEffect, useState } from "react";

type Device = {
    id: number;
    device_name: string | null;
    last_used_at: string | null;
    created_at: string;
};

type Props = { locked: boolean; minutes: number; devices: Device[] };

const DEVICE_NAMES: [RegExp, string][] = [
    [/iPhone/, "iPhone"],
    [/iPad/, "iPad"],
    [/Android/, "Android"],
    [/Windows/, "Windows"],
    [/Mac/, "Mac"],
];

function thisDevice(): string {
    return (
        DEVICE_NAMES.find(([pattern]) =>
            pattern.test(navigator.userAgent),
        )?.[1] ?? "Device"
    );
}

export default function Security({ locked, minutes, devices }: Props) {
    const text = useText();
    const { t, number, date } = text;
    const [password, setPassword] = useState("");
    const [supported, setSupported] = useState<boolean | null>(null);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState<Message>(null);

    useEffect(() => {
        hasDeviceLock()
            .then(setSupported)
            .catch(() => setSupported(false));
    }, []);

    const wrongPassword = t(
        "The password is not correct.",
        "পাসওয়ার্ড সঠিক নয়।",
    );
    const visit = (done: string) => ({
        preserveScroll: true,
        onStart: () => {
            setBusy(true);
            setMessage(null);
        },
        onSuccess: () => {
            setPassword("");
            setMessage({ kind: "good" as const, text: done });
        },
        onError: () =>
            setMessage({ kind: "bad" as const, text: wrongPassword }),
        onFinish: () => setBusy(false),
    });

    const setLock = (on: boolean) =>
        router.put(
            "/patient/security",
            { password, locked: on },
            visit(
                on
                    ? t(
                          "Your health records are locked.",
                          "আপনার স্বাস্থ্য রেকর্ড লক হয়েছে।",
                      )
                    : t("The lock is off.", "লক বন্ধ হয়েছে।"),
            ),
        );

    const add = async () => {
        setBusy(true);
        setMessage(null);

        try {
            await addDevice(password, thisDevice());
            router.reload({
                onSuccess: () => {
                    setPassword("");
                    setMessage({
                        kind: "good",
                        text: t(
                            "Fingerprint or face unlock is on for this device.",
                            "এই ডিভাইসে আঙুলের ছাপ বা মুখ দিয়ে খোলা চালু হয়েছে।",
                        ),
                    });
                },
            });
        } catch (error) {
            setMessage({
                kind: "bad",
                text: wasCancelled(error)
                    ? t(
                          "Cancelled. Nothing changed.",
                          "বাতিল হয়েছে। কিছু বদলায়নি।",
                      )
                    : problem(
                          error,
                          text,
                          t(
                              "This device could not be added. Check your password and try again.",
                              "ডিভাইসটি যোগ করা যায়নি। পাসওয়ার্ড দেখে আবার চেষ্টা করুন।",
                          ),
                      ),
            });
        } finally {
            setBusy(false);
        }
    };

    const remove = (device: Device) =>
        router.delete(`/patient/security/devices/${device.id}`, {
            data: { password },
            ...visit(t("Device removed.", "ডিভাইস সরানো হয়েছে।")),
        });

    const title = t("Privacy lock", "গোপনীয়তা লক");

    return (
        <AppLayout breadcrumbs={[{ title, href: "/patient/security" }]}>
            <Head title={title} />
            <div className="flex max-w-3xl flex-1 flex-col gap-6 p-4 md:p-6">
                <PageIntro icon={Fingerprint} title={title}>
                    {t(
                        `Asks for your fingerprint, face or password before showing prescriptions, medicines, vaccinations, chats and reports. It locks again after ${minutes} minutes without use.`,
                        `প্রেসক্রিপশন, ওষুধ, টিকা, আলাপ ও রিপোর্ট দেখানোর আগে আঙুলের ছাপ, মুখ বা পাসওয়ার্ড চাইবে। ${number(minutes)} মিনিট ব্যবহার না করলে আবার লক হয়ে যাবে।`,
                    )}
                </PageIntro>

                <Notice message={message} />

                <Panel
                    title={
                        locked
                            ? t("The lock is on", "লক চালু আছে")
                            : t("The lock is off", "লক বন্ধ আছে")
                    }
                    action={
                        locked && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() =>
                                    router.post("/patient/security/lock")
                                }
                            >
                                {t("Lock now", "এখনই লক করুন")}
                            </Button>
                        )
                    }
                >
                    <Field
                        label={t("Your password", "আপনার পাসওয়ার্ড")}
                        hint={t(
                            "Needed for every change on this page.",
                            "এই পাতার যেকোনো পরিবর্তনে লাগবে।",
                        )}
                        className="max-w-sm"
                    >
                        <input
                            type="password"
                            autoComplete="current-password"
                            className={fieldClass}
                            value={password}
                            onChange={(event) =>
                                setPassword(event.target.value)
                            }
                        />
                    </Field>
                    <div className="mt-4 flex flex-wrap gap-2">
                        {supported && (
                            <Button
                                type="button"
                                disabled={busy || !password}
                                onClick={add}
                            >
                                <Fingerprint
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                {t(
                                    "Use fingerprint or face on this device",
                                    "এই ডিভাইসে আঙুলের ছাপ বা মুখ ব্যবহার করুন",
                                )}
                            </Button>
                        )}
                        <Button
                            type="button"
                            variant={supported ? "outline" : "default"}
                            disabled={busy || !password}
                            onClick={() => setLock(!locked)}
                        >
                            {locked
                                ? t("Turn the lock off", "লক বন্ধ করুন")
                                : t(
                                      "Lock with password only",
                                      "শুধু পাসওয়ার্ড দিয়ে লক করুন",
                                  )}
                        </Button>
                    </div>
                    {supported === false && (
                        <p className="mt-3 text-sm text-muted-foreground">
                            {t(
                                "This device or browser has no fingerprint or face unlock for websites. The password lock still works.",
                                "এই ডিভাইস বা ব্রাউজারে ওয়েবসাইটের জন্য আঙুলের ছাপ বা মুখের লক নেই। পাসওয়ার্ড লক কাজ করবে।",
                            )}
                        </p>
                    )}
                </Panel>

                <Panel
                    title={t("Your devices", "আপনার ডিভাইস")}
                    hint={t(
                        "Your fingerprint and face stay on the device. We never receive them.",
                        "আঙুলের ছাপ ও মুখের তথ্য ডিভাইসেই থাকে। আমরা কখনো তা পাই না।",
                    )}
                >
                    {devices.length === 0 ? (
                        <Empty>
                            {t("No device added yet.", "এখনো কোনো ডিভাইস নেই।")}
                        </Empty>
                    ) : (
                        <ul className="grid gap-3">
                            {devices.map((device) => (
                                <li
                                    key={device.id}
                                    className="flex flex-wrap items-center justify-between gap-3 text-sm"
                                >
                                    <span>
                                        <span className="font-medium text-foreground">
                                            {device.device_name ??
                                                t("Device", "ডিভাইস")}
                                        </span>
                                        <span className="block text-muted-foreground">
                                            {t("Added", "যোগ হয়েছে")}{" "}
                                            {date(device.created_at)}
                                            {device.last_used_at &&
                                                ` · ${t("last used", "শেষ ব্যবহার")} ${date(device.last_used_at)}`}
                                        </span>
                                    </span>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        disabled={busy || !password}
                                        onClick={() => remove(device)}
                                    >
                                        {t("Remove", "সরান")}
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
            </div>
        </AppLayout>
    );
}
