import { fieldClass } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from "@/Components/ui/popover";
import { useText } from "@/lib/bilingual";
import dayjs from "dayjs";
import { Download } from "lucide-react";
import { useState } from "react";

/** Downloads a hospital list as CSV or PDF, for dates the user picks. */
export default function ExportButtons({
    list,
    hospitalId,
    from: startFrom,
    to: startTo,
    hasDates = true,
}: {
    list: "appointments" | "queue" | "roster" | "blood-stock" | "blood-issues";
    hospitalId?: number | string;
    from?: string;
    to?: string;
    hasDates?: boolean;
}) {
    const { t } = useText();
    const today = dayjs().format("YYYY-MM-DD");
    const [from, setFrom] = useState(startFrom || today);
    const [to, setTo] = useState(startTo || startFrom || today);
    const isBackwards = hasDates && to < from;

    const link = (format: "csv" | "pdf") =>
        route("hospital.export", {
            list,
            format,
            ...(hospitalId ? { hospital_id: hospitalId } : {}),
            ...(hasDates ? { from, to } : {}),
        });

    return (
        <Popover>
            <PopoverTrigger asChild>
                <Button type="button" variant="outline">
                    <Download />
                    {t("Download", "ডাউনলোড")}
                </Button>
            </PopoverTrigger>
            <PopoverContent align="end" className="w-72 space-y-3">
                {hasDates && (
                    <div className="grid gap-3">
                        <label className="space-y-1 text-sm">
                            <span>{t("From", "শুরু")}</span>
                            <input
                                type="date"
                                className={fieldClass}
                                value={from}
                                onChange={(event) =>
                                    setFrom(event.target.value || today)
                                }
                            />
                        </label>
                        <label className="space-y-1 text-sm">
                            <span>{t("To", "শেষ")}</span>
                            <input
                                type="date"
                                className={fieldClass}
                                value={to}
                                onChange={(event) =>
                                    setTo(event.target.value || today)
                                }
                            />
                        </label>
                    </div>
                )}
                {isBackwards ? (
                    <p role="alert" className="text-sm text-destructive">
                        {t(
                            "The last date must not be before the first.",
                            "শেষ তারিখ শুরুর তারিখের আগে হতে পারে না।",
                        )}
                    </p>
                ) : (
                    <div className="flex gap-2">
                        <Button asChild size="sm" className="flex-1">
                            <a href={link("csv")}>CSV</a>
                        </Button>
                        <Button
                            asChild
                            size="sm"
                            variant="outline"
                            className="flex-1"
                        >
                            <a
                                href={link("pdf")}
                                target="_blank"
                                rel="noreferrer"
                            >
                                PDF
                            </a>
                        </Button>
                    </div>
                )}
            </PopoverContent>
        </Popover>
    );
}
