import {
    Field,
    type Message,
    Notice,
    fieldClass,
} from "@/Components/patient/ui";
import QrCamera from "@/Components/qr-camera";
import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { problem, send } from "@/lib/patient-api";
import { type FormEvent, useCallback, useRef, useState } from "react";

/** Adds every medicine of a prescription from its QR code. */
export default function QrScan({
    onSaved,
}: {
    onSaved: (added: number, needTimes: number) => void;
}) {
    const text = useText();
    const { t } = text;
    const sending = useRef(false);
    const [code, setCode] = useState("");
    const [message, setMessage] = useState<Message>(null);

    const add = useCallback(
        async (scanned: string) => {
            if (sending.current) {
                return;
            }

            sending.current = true;

            try {
                const { data } = await send<{
                    data: { added: number; needs_schedule: number[] };
                }>("scan/qr", { qr_token: scanned });
                onSaved(data.added, data.needs_schedule.length);
            } catch (error) {
                setMessage({
                    kind: "bad",
                    text: problem(
                        error,
                        text,
                        t(
                            "This is not a valid prescription code.",
                            "এটি সঠিক প্রেসক্রিপশন কোড নয়।",
                        ),
                    ),
                });
                // A moment to move the camera away from the refused code.
                setTimeout(() => (sending.current = false), 2500);
            }
        },
        // The texts change only with a full page change.
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [onSaved],
    );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        void add(code);
    };

    return (
        <div className="grid gap-4">
            <QrCamera onFound={(found) => void add(found)} />
            <form onSubmit={submit} className="grid gap-3">
                <Field label={t("Code or link", "কোড বা লিংক")}>
                    <input
                        className={fieldClass}
                        value={code}
                        onChange={(event) => setCode(event.target.value)}
                        required
                    />
                </Field>
                <Notice message={message} />
                <Button type="submit" className="justify-self-end">
                    {t("Add medicines", "ওষুধ যোগ করুন")}
                </Button>
            </form>
        </div>
    );
}
