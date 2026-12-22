import { useText } from "@/lib/bilingual";
import { useEffect, useRef, useState } from "react";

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

/** Shows the camera and reports every QR code it sees. Explains the alternative where scanning is not possible. */
export default function QrCamera({
    onFound,
}: {
    onFound: (code: string) => void;
}) {
    const { t } = useText();
    const video = useRef<HTMLVideoElement>(null);
    const report = useRef(onFound);
    const [canScan, setCanScan] = useState<boolean | null>(null);

    useEffect(() => {
        report.current = onFound;
    }, [onFound]);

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
                    report.current(found.rawValue);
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
    }, []);

    return (
        <>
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
        </>
    );
}
