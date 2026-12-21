import MedicineForm, {
    type DoseTime,
    emptyDraft,
} from "@/Components/patient/medicine-form";
import { type Message, Notice } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { problem, send } from "@/lib/patient-api";
import { Camera, LoaderCircle, TriangleAlert } from "lucide-react";
import { type ChangeEvent, useState } from "react";

type Suggestion = {
    medicine_name: string;
    strength: string | null;
    dosage: string | null;
    duration: string | null;
    instructions: string | null;
    unclear: boolean;
    end_date: string | null;
    schedules: DoseTime[];
};

const LONGEST_SIDE = 2000;

/** Phone photos are far larger than needed to read text. */
async function shrink(file: File): Promise<Blob> {
    const picture = await createImageBitmap(file);
    const scale = Math.min(
        1,
        LONGEST_SIDE / Math.max(picture.width, picture.height),
    );
    const canvas = document.createElement("canvas");

    canvas.width = Math.round(picture.width * scale);
    canvas.height = Math.round(picture.height * scale);
    canvas
        .getContext("2d")!
        .drawImage(picture, 0, 0, canvas.width, canvas.height);

    return new Promise((resolve, reject) =>
        canvas.toBlob(
            (blob) => (blob ? resolve(blob) : reject(new Error("No image"))),
            "image/jpeg",
            0.9,
        ),
    );
}

/** Reads a paper prescription, then has the patient check each medicine. */
export default function PhotoScan({
    onSaved,
    onDone,
}: {
    onSaved: () => void;
    onDone: () => void;
}) {
    const text = useText();
    const { t } = text;
    const [reading, setReading] = useState(false);
    const [found, setFound] = useState<Suggestion[]>([]);
    const [index, setIndex] = useState(0);
    const [photo, setPhoto] = useState<string | null>(null);
    const [message, setMessage] = useState<Message>(null);

    const read = async (event: ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0];
        event.target.value = "";

        if (!file) {
            return;
        }

        setReading(true);
        setMessage(null);

        try {
            const picture = await shrink(file);
            const form = new FormData();
            form.append("prescription_image", picture, "prescription.jpg");
            const { data } = await send<{
                data: { medicines: Suggestion[] };
            }>("scan/photo", form);
            setPhoto(URL.createObjectURL(picture));
            setFound(data.medicines);
        } catch (error) {
            setMessage({
                kind: "bad",
                text: problem(
                    error,
                    text,
                    t(
                        "The photo could not be read. Try a sharper photo, or type the medicines.",
                        "ছবিটি পড়া যায়নি। আরও স্পষ্ট ছবি তুলুন, অথবা ওষুধগুলো লিখে যোগ করুন।",
                    ),
                ),
            });
        } finally {
            setReading(false);
        }
    };

    const next = () =>
        index + 1 < found.length ? setIndex(index + 1) : onDone();

    const suggestion = found[index];

    if (suggestion) {
        return (
            <div className="grid gap-4">
                <p className="text-sm font-medium text-foreground">
                    {t(
                        `Medicine ${index + 1} of ${found.length}`,
                        `ওষুধ ${text.number(index + 1)} / ${text.number(found.length)}`,
                    )}
                </p>
                <p className="flex gap-2 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
                    <TriangleAlert
                        className="mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />
                    {suggestion.unclear
                        ? t(
                              "Part of this could not be read with certainty. Compare it with the paper, or ask your pharmacist.",
                              "এর কিছু অংশ নিশ্চিতভাবে পড়া যায়নি। কাগজের সঙ্গে মিলিয়ে নিন, অথবা ফার্মাসিস্টকে জিজ্ঞেস করুন।",
                          )
                        : t(
                              "Read by a computer. Check the name, strength and dose against the paper before saving.",
                              "এটি কম্পিউটার পড়েছে। সেভ করার আগে নাম, শক্তি ও ডোজ কাগজের সঙ্গে মিলিয়ে নিন।",
                          )}
                </p>
                {(suggestion.dosage || suggestion.duration) && (
                    <p className="text-sm text-muted-foreground">
                        {t("Written on the paper:", "কাগজে লেখা:")}{" "}
                        <span className="font-medium text-foreground">
                            {[suggestion.dosage, suggestion.duration]
                                .filter(Boolean)
                                .join(" · ")}
                        </span>
                    </p>
                )}
                {photo && (
                    <a href={photo} target="_blank" rel="noopener noreferrer">
                        <img
                            src={photo}
                            alt={t("Your prescription", "আপনার প্রেসক্রিপশন")}
                            className="max-h-48 w-full rounded-lg object-contain"
                        />
                    </a>
                )}
                <MedicineForm
                    key={index}
                    source="ocr_scan"
                    draft={{
                        ...emptyDraft(),
                        medicine_name: suggestion.medicine_name,
                        strength: suggestion.strength ?? "",
                        end_date: suggestion.end_date ?? "",
                        instructions: suggestion.instructions ?? "",
                        // No guessed time when the dose could not be read.
                        schedules: suggestion.schedules,
                    }}
                    onSaved={() => {
                        onSaved();
                        next();
                    }}
                    onCancel={next}
                />
            </div>
        );
    }

    return (
        <div className="grid gap-4">
            <p className="text-sm text-muted-foreground">
                {t(
                    "Take a sharp photo in good light with the whole page in view. It is sent to an AI service to be read and is not kept. You check every medicine before it is saved.",
                    "ভালো আলোতে পুরো কাগজের স্পষ্ট ছবি তুলুন। পড়ার জন্য ছবিটি একটি এআই সেবায় পাঠানো হয়, রাখা হয় না। সেভ হওয়ার আগে প্রতিটি ওষুধ আপনি দেখে নেবেন।",
                )}
            </p>
            <Notice message={message} />
            {reading ? (
                <p
                    role="status"
                    className="flex items-center gap-2 text-sm text-foreground"
                >
                    <LoaderCircle
                        className="size-4 animate-spin"
                        aria-hidden="true"
                    />
                    {t("Reading the photo…", "ছবি পড়া হচ্ছে…")}
                </p>
            ) : (
                <div className="flex flex-wrap gap-2">
                    <Button asChild>
                        <label className="cursor-pointer">
                            <Camera className="size-4" aria-hidden="true" />
                            {t("Take a photo", "ছবি তুলুন")}
                            <input
                                type="file"
                                accept="image/*"
                                capture="environment"
                                className="sr-only"
                                onChange={read}
                            />
                        </label>
                    </Button>
                    <Button asChild variant="outline">
                        <label className="cursor-pointer">
                            {t("Choose a picture", "ছবি বেছে নিন")}
                            <input
                                type="file"
                                accept="image/*"
                                className="sr-only"
                                onChange={read}
                            />
                        </label>
                    </Button>
                </div>
            )}
        </div>
    );
}
