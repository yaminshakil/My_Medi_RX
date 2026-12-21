import { type Message, Notice, Panel } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import axios from "axios";
import { useEffect, useState } from "react";

function keyBytes(key: string): Uint8Array<ArrayBuffer> {
    const text = atob(key.replace(/-/g, "+").replace(/_/g, "/"));

    return Uint8Array.from(text, (letter) => letter.charCodeAt(0));
}

/** Turns lock-screen alerts on or off for the phone or computer in use. */
export default function AlertsSwitch({ pushKey }: { pushKey: string | null }) {
    const { t } = useText();
    const [isOn, setIsOn] = useState<boolean | null>(null);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState<Message>(null);
    const supported =
        typeof window !== "undefined" &&
        "serviceWorker" in navigator &&
        "PushManager" in window &&
        "Notification" in window;

    useEffect(() => {
        if (!supported) {
            return;
        }

        navigator.serviceWorker
            .getRegistration("/sw.js")
            .then((registration) => registration?.pushManager.getSubscription())
            .then((subscription) => setIsOn(Boolean(subscription)))
            .catch(() => setIsOn(false));
    }, [supported]);

    if (!pushKey) {
        return null;
    }

    const turnOn = async () => {
        if ((await Notification.requestPermission()) !== "granted") {
            setMessage({
                kind: "bad",
                text: t(
                    "Alerts are blocked for this site. Allow notifications in your browser settings, then try again.",
                    "এই সাইটের নোটিফিকেশন বন্ধ আছে। ব্রাউজারের সেটিংস থেকে অনুমতি দিয়ে আবার চেষ্টা করুন।",
                ),
            });
            return;
        }

        await navigator.serviceWorker.register("/sw.js");
        const registration = await navigator.serviceWorker.ready;
        const subscription = await registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: keyBytes(pushKey),
        });

        try {
            await axios.post("/push-subscriptions", subscription.toJSON());
        } catch (error) {
            await subscription.unsubscribe();
            throw error;
        }

        setIsOn(true);
        setMessage({
            kind: "good",
            text: t(
                "Alerts are on for this device.",
                "এই ডিভাইসে অ্যালার্ট চালু হয়েছে।",
            ),
        });
    };

    const turnOff = async () => {
        const registration =
            await navigator.serviceWorker.getRegistration("/sw.js");
        const subscription = await registration?.pushManager.getSubscription();

        if (subscription) {
            await axios.delete("/push-subscriptions", {
                data: { endpoint: subscription.endpoint },
            });
            await subscription.unsubscribe();
        }

        setIsOn(false);
        setMessage(null);
    };

    const change = async () => {
        setBusy(true);

        try {
            await (isOn ? turnOff() : turnOn());
        } catch {
            setMessage({
                kind: "bad",
                text: t(
                    "Alerts could not be changed. Try again.",
                    "অ্যালার্ট বদলানো যায়নি। আবার চেষ্টা করুন।",
                ),
            });
        } finally {
            setBusy(false);
        }
    };

    return (
        <Panel
            title={t("Alerts on this device", "এই ডিভাইসে অ্যালার্ট")}
            hint={
                supported
                    ? t(
                          "Get reminders even when this page is closed, and mark a dose as taken or snooze it from the lock screen.",
                          "এই পাতা বন্ধ থাকলেও মনে করিয়ে দেওয়া হবে। লক স্ক্রিন থেকেই ওষুধ নেওয়া হয়েছে জানাতে বা পরে মনে করাতে বলতে পারবেন।",
                      )
                    : t(
                          "This browser cannot show alerts. On an iPhone, open this site in Safari, tap Share, choose “Add to Home Screen”, and open it from there.",
                          "এই ব্রাউজারে অ্যালার্ট দেখানো যায় না। আইফোনে সাফারিতে সাইটটি খুলে Share চাপুন, “Add to Home Screen” বেছে নিন, তারপর সেখান থেকে খুলুন।",
                      )
            }
            action={
                supported && isOn !== null ? (
                    <Button
                        type="button"
                        variant={isOn ? "outline" : "default"}
                        disabled={busy}
                        onClick={change}
                    >
                        {isOn
                            ? t("Turn off", "বন্ধ করুন")
                            : t("Turn on alerts", "অ্যালার্ট চালু করুন")}
                    </Button>
                ) : undefined
            }
        >
            <Notice message={message} />
        </Panel>
    );
}
