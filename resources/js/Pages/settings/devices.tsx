import {
    Empty,
    Field,
    type Message,
    Notice,
    Panel,
    fieldClass,
} from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import AppLayout from "@/Layouts/app-layout";
import SettingsLayout from "@/Layouts/settings/layout";
import { useText } from "@/lib/bilingual";
import {
    addDevice,
    hasDeviceLock,
    thisDevice,
    wasCancelled,
} from "@/lib/passkey";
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

export default function Devices({ devices }: { devices: Device[] }) {
    const text = useText();
    const { t, date } = text;
    const [password, setPassword] = useState("");
    const [supported, setSupported] = useState<boolean | null>(null);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState<Message>(null);

    useEffect(() => {
        hasDeviceLock()
            .then(setSupported)
            .catch(() => setSupported(false));
    }, []);

    const add = async () => {
        setBusy(true);
        setMessage(null);

        try {
            await addDevice(password, thisDevice(), "sign-in");
            router.reload({
                onSuccess: () => {
                    setPassword("");
                    setMessage({
                        kind: "good",
                        text: t(
                            "Done. You can now sign in on this device with your fingerprint or face.",
                            "হয়ে গেছে। এখন এই ডিভাইসে আঙুলের ছাপ বা মুখ দিয়ে সাইন ইন করতে পারবেন।",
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
        router.delete(route("devices.destroy", device.id), {
            data: { password },
            preserveScroll: true,
            onStart: () => {
                setBusy(true);
                setMessage(null);
            },
            onSuccess: () => {
                setPassword("");
                setMessage({
                    kind: "good",
                    text: t("Device removed.", "ডিভাইস সরানো হয়েছে।"),
                });
            },
            onError: () =>
                setMessage({
                    kind: "bad",
                    text: t(
                        "The password is not correct.",
                        "পাসওয়ার্ড সঠিক নয়।",
                    ),
                }),
            onFinish: () => setBusy(false),
        });

    const title = t("Fingerprint sign-in", "আঙুলের ছাপে সাইন ইন");

    return (
        <AppLayout breadcrumbs={[{ title, href: "/admin/settings/devices" }]}>
            <Head title={title} />
            <SettingsLayout>
                <div className="grid gap-6">
                    <Notice message={message} />
                    <Panel
                        title={title}
                        hint={t(
                            "Sign in, and confirm attendance, with the fingerprint or face check on your own phone or computer.",
                            "নিজের ফোন বা কম্পিউটারের আঙুলের ছাপ বা মুখ দিয়ে সাইন ইন করুন ও উপস্থিতি নিশ্চিত করুন।",
                        )}
                    >
                        <Field
                            label={t("Your password", "আপনার পাসওয়ার্ড")}
                            hint={t(
                                "Needed to add or remove a device.",
                                "ডিভাইস যোগ বা সরাতে লাগবে।",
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
                        {supported ? (
                            <Button
                                type="button"
                                className="mt-4"
                                disabled={busy || !password}
                                onClick={add}
                            >
                                <Fingerprint
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                {t("Add this device", "এই ডিভাইস যোগ করুন")}
                            </Button>
                        ) : (
                            supported === false && (
                                <p className="mt-4 text-sm text-muted-foreground">
                                    {t(
                                        "This device or browser has no fingerprint or face check for websites. Open this page on your phone.",
                                        "এই ডিভাইস বা ব্রাউজারে ওয়েবসাইটের জন্য আঙুলের ছাপ বা মুখ যাচাই নেই। ফোন থেকে এই পাতা খুলুন।",
                                    )}
                                </p>
                            )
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
                                {t(
                                    "No device added yet.",
                                    "এখনো কোনো ডিভাইস নেই।",
                                )}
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
            </SettingsLayout>
        </AppLayout>
    );
}
