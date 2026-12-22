import { Problem, StatusTag, forInput, useFlash } from "@/Components/admin/ui";
import { Field, Notice, Panel, fieldClass } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { useForm } from "@inertiajs/react";
import { type FormEvent } from "react";

export type Account = {
    status: string;
    reason: string | null;
    until: string | null;
};

/** Blocks an account for a time or for good, and opens it again. */
export function AccountStatusPanel({
    userId,
    account,
    canSuspend,
}: {
    userId: number;
    account: Account;
    canSuspend: boolean;
}) {
    const { t, dateTime } = useText();
    const flash = useFlash();
    const form = useForm({ reason: "", until: "" });
    const isSuspended = account.status === "suspended";
    const send = (status: string) => {
        form.transform((data) => ({ ...data, status }));
        form.patch(route("admin.users.status", userId), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };
    const suspend = (event: FormEvent) => {
        event.preventDefault();
        send("suspended");
    };

    return (
        <Panel
            title={t("Account status", "অ্যাকাউন্টের অবস্থা")}
            action={<StatusTag status={account.status} />}
        >
            <div className="space-y-4">
                <Notice message={flash} />
                {isSuspended && (
                    <div className="text-sm text-foreground">
                        <p>
                            <strong>{t("Reason: ", "কারণ: ")}</strong>
                            {account.reason ?? "—"}
                        </p>
                        <p>
                            <strong>{t("Until: ", "যতদিন: ")}</strong>
                            {account.until
                                ? dateTime(account.until)
                                : t(
                                      "someone reactivates it",
                                      "কেউ আবার চালু না করা পর্যন্ত",
                                  )}
                        </p>
                    </div>
                )}
                {canSuspend &&
                    (account.status !== "active" ? (
                        <>
                            <Button
                                disabled={form.processing}
                                onClick={() => send("active")}
                            >
                                {t(
                                    "Reactivate account",
                                    "অ্যাকাউন্ট চালু করুন",
                                )}
                            </Button>
                            <Problem>
                                {(form.errors as Record<string, string>).status}
                            </Problem>
                        </>
                    ) : (
                        <form
                            onSubmit={suspend}
                            className="grid gap-4 sm:grid-cols-2"
                        >
                            <Field
                                label={t("Reason", "কারণ")}
                                hint={t(
                                    "Kept for the staff who look at this account.",
                                    "যে স্টাফ এই অ্যাকাউন্ট দেখবেন তার জন্য রাখা হয়।",
                                )}
                            >
                                <input
                                    required
                                    maxLength={500}
                                    className={fieldClass}
                                    value={form.data.reason}
                                    onChange={(event) =>
                                        form.setData(
                                            "reason",
                                            event.target.value,
                                        )
                                    }
                                />
                                <Problem>{form.errors.reason}</Problem>
                            </Field>
                            <Field
                                label={t("Until (optional)", "যতদিন (ঐচ্ছিক)")}
                                hint={t(
                                    "Leave empty to suspend until you reactivate it.",
                                    "আবার চালু না করা পর্যন্ত স্থগিত রাখতে খালি রাখুন।",
                                )}
                            >
                                <input
                                    type="datetime-local"
                                    min={forInput(new Date().toISOString())}
                                    className={fieldClass}
                                    value={form.data.until}
                                    onChange={(event) =>
                                        form.setData(
                                            "until",
                                            event.target.value,
                                        )
                                    }
                                />
                                <Problem>{form.errors.until}</Problem>
                            </Field>
                            <div className="sm:col-span-2">
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    disabled={form.processing}
                                >
                                    {t(
                                        "Suspend account",
                                        "অ্যাকাউন্ট স্থগিত করুন",
                                    )}
                                </Button>
                            </div>
                        </form>
                    ))}
            </div>
        </Panel>
    );
}
