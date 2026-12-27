import { Button } from "@/Components/ui/button";
import { Input } from "@/Components/ui/input";
import { useText } from "@/lib/bilingual";
import { problem } from "@/lib/patient-api";
import axios from "axios";
import { KeyRound } from "lucide-react";
import { useEffect, useState } from "react";

/** The way in without a password: a one-time code. */
export default function QuickSignIn({
    identity,
    remember,
    onIdentityMissing,
}: {
    /** The email address or mobile number typed on the login form. */
    identity: string;
    remember: boolean;
    onIdentityMissing: () => void;
}) {
    const text = useText();
    const { t, number } = text;
    const [minutes, setMinutes] = useState<number | null>(null);
    const [code, setCode] = useState("");
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState("");

    // A code belongs to the account it was sent to.
    useEffect(() => {
        setMinutes(null);
        setCode("");
        setError("");
    }, [identity]);

    const run = async (action: () => Promise<void>, fallback: string) => {
        setBusy(true);
        setError("");

        try {
            await action();
        } catch (failure) {
            setError(problem(failure, text, fallback));
        } finally {
            setBusy(false);
        }
    };

    const send = () => {
        if (!identity.trim()) {
            onIdentityMissing();

            return;
        }

        run(
            async () => {
                const { data } = await axios.post<{ minutes: number }>(
                    "/login/code",
                    { email: identity },
                );
                setMinutes(data.minutes);
            },
            t(
                "The code could not be sent. Try again.",
                "কোড পাঠানো যায়নি। আবার চেষ্টা করুন।",
            ),
        );
    };

    const check = () =>
        run(
            async () => {
                const { data } = await axios.post<{ redirect: string }>(
                    "/login/code/check",
                    { email: identity, code, remember },
                );
                window.location.assign(data.redirect);
            },
            t(
                "This code is wrong or has expired. Ask for a new one.",
                "কোডটি ভুল বা মেয়াদ শেষ। নতুন কোড নিন।",
            ),
        );

    return (
        <div className="grid gap-3 border-t border-white/25 pt-5">
            {minutes === null ? (
                <Button
                    type="button"
                    variant="secondary"
                    className="w-full"
                    disabled={busy}
                    onClick={send}
                >
                    <KeyRound className="size-4" aria-hidden="true" />
                    {t(
                        "Sign in with a one-time code",
                        "এককালীন কোড দিয়ে সাইন ইন",
                    )}
                </Button>
            ) : (
                <div className="grid gap-2 text-white">
                    <label htmlFor="login-code" className="text-sm">
                        {t(
                            `If an account exists, we emailed it a 6-digit code. It works for ${minutes} minutes.`,
                            `অ্যাকাউন্ট থাকলে তার ইমেইলে ৬ সংখ্যার কোড পাঠানো হয়েছে। ${number(minutes)} মিনিট কাজ করবে।`,
                        )}
                    </label>
                    <div className="flex gap-2">
                        <Input
                            id="login-code"
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            maxLength={6}
                            autoFocus
                            value={code}
                            onChange={(event) =>
                                setCode(event.target.value.replace(/\D/g, ""))
                            }
                            onKeyDown={(event) => {
                                if (event.key === "Enter") {
                                    event.preventDefault();

                                    if (code.length === 6) {
                                        check();
                                    }
                                }
                            }}
                        />
                        <Button
                            type="button"
                            variant="secondary"
                            disabled={busy || code.length !== 6}
                            onClick={check}
                        >
                            {t("Sign in", "সাইন ইন")}
                        </Button>
                    </div>
                    <button
                        type="button"
                        className="justify-self-start text-sm underline"
                        disabled={busy}
                        onClick={send}
                    >
                        {t("Send a new code", "নতুন কোড পাঠান")}
                    </button>
                </div>
            )}
            {error && (
                <p
                    role="alert"
                    className="rounded-md bg-red-50 px-2.5 py-1.5 text-sm text-red-700 dark:bg-red-950/80 dark:text-red-200"
                >
                    {error}
                </p>
            )}
        </div>
    );
}
