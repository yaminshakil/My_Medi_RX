import {
    ConfirmButton,
    type Message,
    Notice,
    Panel,
} from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { router } from "@inertiajs/react";
import { Eraser, Upload } from "lucide-react";
import { type PointerEvent, useRef, useState } from "react";

/** White in dark mode too, as the ink is dark. */
const PAPER = { backgroundColor: "#ffffff" };
const WIDTH = 600;
const HEIGHT = 200;

/** Draws or uploads the signature printed on the doctor's prescriptions. */
export default function SignaturePanel({
    signature,
}: {
    signature: string | null;
}) {
    const { t } = useText();
    const canvas = useRef<HTMLCanvasElement>(null);
    const [drawing, setDrawing] = useState(false);
    const [hasInk, setHasInk] = useState(false);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState<Message>(null);

    const point = (event: PointerEvent<HTMLCanvasElement>) => {
        const box = event.currentTarget.getBoundingClientRect();

        return [
            ((event.clientX - box.left) / box.width) * WIDTH,
            ((event.clientY - box.top) / box.height) * HEIGHT,
        ] as const;
    };

    const begin = (event: PointerEvent<HTMLCanvasElement>) => {
        const pen = canvas.current?.getContext("2d");

        if (!pen) {
            return;
        }

        event.currentTarget.setPointerCapture(event.pointerId);
        pen.lineWidth = 4;
        pen.lineCap = "round";
        pen.lineJoin = "round";
        // Always dark ink: it is printed on white paper.
        pen.strokeStyle = "#0f172a";
        pen.beginPath();
        pen.moveTo(...point(event));
        setDrawing(true);
    };

    const draw = (event: PointerEvent<HTMLCanvasElement>) => {
        const pen = canvas.current?.getContext("2d");

        if (!drawing || !pen) {
            return;
        }

        pen.lineTo(...point(event));
        pen.stroke();
        setHasInk(true);
    };

    const clear = () => {
        canvas.current?.getContext("2d")?.clearRect(0, 0, WIDTH, HEIGHT);
        setHasInk(false);
    };

    const save = (file: Blob, name: string) =>
        router.post(
            route("doctor.signature.store"),
            { signature: new File([file], name, { type: file.type }) },
            {
                preserveScroll: true,
                onStart: () => {
                    setBusy(true);
                    setMessage(null);
                },
                onSuccess: () => {
                    clear();
                    setMessage({
                        kind: "good",
                        text: t(
                            "Signature saved. It appears on new prescriptions; old ones stay as they were.",
                            "স্বাক্ষর সংরক্ষণ হয়েছে। নতুন প্রেসক্রিপশনে দেখা যাবে; পুরোনোগুলো আগের মতোই থাকবে।",
                        ),
                    });
                },
                onError: (errors) =>
                    setMessage({
                        kind: "bad",
                        text: t(
                            errors.signature ?? "The picture was not saved.",
                            "ছবিটি সংরক্ষণ হয়নি। ১ এমবির কম জেপিজি বা পিএনজি ছবি দিন।",
                        ),
                    }),
                onFinish: () => setBusy(false),
            },
        );

    const remove = () =>
        router.delete(route("doctor.signature.destroy"), {
            preserveScroll: true,
            onSuccess: () =>
                setMessage({
                    kind: "good",
                    text: t(
                        "Signature removed. New prescriptions will have an empty line.",
                        "স্বাক্ষর সরানো হয়েছে। নতুন প্রেসক্রিপশনে খালি দাগ থাকবে।",
                    ),
                }),
        });

    return (
        <Panel
            className="w-full"
            title={t("Signature", "স্বাক্ষর")}
            hint={t(
                "Printed on every prescription you issue. Only prescriptions show it.",
                "আপনার প্রতিটি প্রেসক্রিপশনে ছাপা হবে। অন্য কোথাও দেখানো হয় না।",
            )}
        >
            <div className="grid gap-4">
                <Notice message={message} />
                {signature && (
                    <div className="flex flex-wrap items-center gap-4">
                        <img
                            src={signature}
                            alt={t("Your signature", "আপনার স্বাক্ষর")}
                            className="h-20 max-w-full rounded-md border object-contain p-2"
                            style={PAPER}
                        />
                        <ConfirmButton
                            question={t("Remove it?", "সরাবেন?")}
                            onConfirm={remove}
                        >
                            {t("Remove", "সরান")}
                        </ConfirmButton>
                    </div>
                )}
                <div>
                    <p className="mb-2 text-sm font-medium text-foreground">
                        {signature
                            ? t("Draw a new one", "নতুন করে আঁকুন")
                            : t("Draw your signature", "আপনার স্বাক্ষর আঁকুন")}
                    </p>
                    <canvas
                        ref={canvas}
                        width={WIDTH}
                        height={HEIGHT}
                        role="img"
                        aria-label={t("Signature pad", "স্বাক্ষরের জায়গা")}
                        className="w-full max-w-xl touch-none rounded-md border-2 border-dashed border-input"
                        style={PAPER}
                        onPointerDown={begin}
                        onPointerMove={draw}
                        onPointerUp={() => setDrawing(false)}
                        onPointerCancel={() => setDrawing(false)}
                    />
                </div>
                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        disabled={!hasInk || busy}
                        onClick={() =>
                            canvas.current?.toBlob(
                                (file) => file && save(file, "signature.png"),
                                "image/png",
                            )
                        }
                    >
                        {t("Save signature", "স্বাক্ষর সংরক্ষণ")}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={!hasInk}
                        onClick={clear}
                    >
                        <Eraser className="size-4" aria-hidden="true" />
                        {t("Clear", "মুছুন")}
                    </Button>
                    <Button type="button" variant="outline" asChild>
                        <label className="cursor-pointer">
                            <Upload className="size-4" aria-hidden="true" />
                            {t("Upload a picture", "ছবি আপলোড করুন")}
                            <input
                                type="file"
                                accept="image/png,image/jpeg"
                                className="sr-only"
                                disabled={busy}
                                onChange={(event) => {
                                    const file = event.target.files?.[0];
                                    event.target.value = "";

                                    if (file) {
                                        save(file, file.name);
                                    }
                                }}
                            />
                        </label>
                    </Button>
                </div>
            </div>
        </Panel>
    );
}
