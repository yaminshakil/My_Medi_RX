import {
    Field,
    type Message,
    Notice,
    fieldClass,
} from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { problem, send } from "@/lib/patient-api";
import {
    type FormEvent,
    useCallback,
    useEffect,
    useRef,
    useState,
} from "react";

type Detector = {
    detect: (source: HTMLVideoElement) => Promise<{ rawValue: string }[]>;
};

const MILLISECONDS_BETWEEN_LOOKS = 300;

async function createDetector(): Promise<Detector | null> {
    const Barcode = (
        window as unknown as {
            BarcodeDetector?: {
                new (options: { formats: string[] }): Detector;
                getSupportedFormats: () => Promise<string[]>;
            };
        }
    ).BarcodeDetector;

    if (
        !Barcode ||
        !(await Barcode.getSupportedFormats()).includes("qr_code")
    ) {
        return null;
    }

    return new Barcode({ formats: ["qr_code"] });
}

/** Adds every medicine of a prescription from its QR code. */
export default function QrScan({
    onSaved,
}: {
    onSaved: (added: number, needTimes: number) => void;
}) {
    const text = useText();
    const { t } = text;
    const video = useRef<HTMLVideoElement>(null);
    const sending = useRef(false);
    const [canScan, setCanScan] = useState<boolean | null>(null);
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

    useEffect(() => {
        let stopped = false;
        let stream: MediaStream | undefined;
        let timer: ReturnType<typeof setTimeout>;

        const start = async () => {
            const detector = await createDetector();

            if (!detector || !navigator.mediaDevices) {
                setCanScan(false);
                return;
            }

            stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: "environment" },
            });

            if (stopped) {
                stream.getTracks().forEach((track) => track.stop());
                return;
            }

            setCanScan(true);
            video.current!.srcObject = stream;
            await video.current!.play();

            const look = async () => {
                const [found] = await detector
                    .detect(video.current!)
                    .catch(() => []);

                if (stopped) {
                    return;
                }

                if (found) {
                    void add(found.rawValue);
                }

                timer = setTimeout(look, MILLISECONDS_BETWEEN_LOOKS);
            };

            void look();
        };

        start().catch(() => !stopped && setCanScan(false));

        return () => {
            stopped = true;
            clearTimeout(timer);
            stream?.getTracks().forEach((track) => track.stop());
        };
    }, [add]);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        void add(code);
    };

    return (
        <div className="grid gap-4">
            <video
                ref={video}
                muted
                playsInline
                hidden={!canScan}
                className="aspect-square max-h-72 w-full rounded-lg bg-black object-cover"
            />
            <p className="text-sm text-muted-foreground">
                {canScan
                    ? t(
                          "Point the camera at the QR code on the prescription.",
                          "প্রেসক্রিপশনের QR কোডের দিকে ক্যামেরা ধরুন।",
                      )
                    : canScan === false
                      ? t(
                            "This browser cannot scan here. Open your phone’s camera app, point it at the QR code and tap the link, or paste the link below.",
                            "এই ব্রাউজারে স্ক্যান করা যায় না। ফোনের ক্যামেরা অ্যাপ দিয়ে QR কোডটি ধরে লিংকে চাপুন, অথবা লিংকটি নিচে পেস্ট করুন।",
                        )
                      : t("Starting the camera…", "ক্যামেরা চালু হচ্ছে…")}
            </p>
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
