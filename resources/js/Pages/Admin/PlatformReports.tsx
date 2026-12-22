import { AdminPage } from "@/Components/admin/ui";
import { Empty, Field, Panel, fieldClass } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { today, useText } from "@/lib/bilingual";
import { FileDown } from "lucide-react";
import { useState } from "react";

type Props = { reports: string[]; intervals: string[]; pdfRows: number };

function monthAgo(): string {
    const day = new Date(`${today()}T00:00:00Z`);
    day.setUTCDate(day.getUTCDate() - 29);

    return day.toISOString().slice(0, 10);
}

export default function PlatformReports({
    reports,
    intervals,
    pdfRows,
}: Props) {
    const { t, number } = useText();
    const [from, setFrom] = useState(monthAgo);
    const [to, setTo] = useState(today);
    const [interval, setInterval] = useState(intervals[0]);
    const isWrong = from > to;
    const about: Record<string, [string, string]> = {
        analytics: [
            t("Platform analytics", "প্ল্যাটফর্মের পরিসংখ্যান"),
            t(
                "Growth, prescriptions, QR scans, regions and doses taken",
                "বৃদ্ধি, প্রেসক্রিপশন, QR স্ক্যান, এলাকা ও ওষুধ সেবন",
            ),
        ],
        users: [
            t("User accounts", "ব্যবহারকারীর অ্যাকাউন্ট"),
            t("Contact details, role and status", "যোগাযোগ, ভূমিকা ও অবস্থা"),
        ],
        doctors: [
            t("Doctors", "ডাক্তার"),
            t(
                "BMDC number, approval and number of prescriptions",
                "BMDC নম্বর, অনুমোদন ও প্রেসক্রিপশনের সংখ্যা",
            ),
        ],
        prescriptions: [
            t("Prescriptions", "প্রেসক্রিপশন"),
            t(
                "Number, doctor, status, scans and flags, without diagnosis",
                "নম্বর, ডাক্তার, অবস্থা, স্ক্যান ও চিহ্ন, রোগের তথ্য ছাড়া",
            ),
        ],
        audit: [
            t("System log", "সিস্টেম লগ"),
            t(
                "Errors, sign-ins and staff actions",
                "ত্রুটি, সাইন-ইন ও স্টাফের কাজ",
            ),
        ],
    };
    const names: Record<string, string> = {
        daily: t("Daily, last 30 days", "দৈনিক, শেষ ৩০ দিন"),
        weekly: t("Weekly, last 12 weeks", "সাপ্তাহিক, শেষ ১২ সপ্তাহ"),
        monthly: t("Monthly, last 12 months", "মাসিক, শেষ ১২ মাস"),
    };

    return (
        <AdminPage
            icon={FileDown}
            title={t("PDF and CSV reports", "PDF ও CSV রিপোর্ট")}
            intro={t(
                `CSV has every row. PDF has at most ${number(pdfRows)} rows; a report with Bangla text opens as a page to save as PDF.`,
                `CSV-তে সব সারি থাকে। PDF-এ সর্বোচ্চ ${number(pdfRows)}টি সারি থাকে; বাংলা লেখা থাকলে রিপোর্ট একটি পাতা হিসেবে খোলে, সেখান থেকে PDF সংরক্ষণ করা যায়।`,
            )}
            href={route("admin.platform-reports.index")}
        >
            <Panel title={t("Time", "সময়")}>
                <div className="grid gap-4 sm:grid-cols-3">
                    <Field label={t("From", "শুরু")}>
                        <input
                            type="date"
                            className={fieldClass}
                            value={from}
                            max={to}
                            onChange={(event) => setFrom(event.target.value)}
                        />
                    </Field>
                    <Field label={t("To", "শেষ")}>
                        <input
                            type="date"
                            className={fieldClass}
                            value={to}
                            onChange={(event) => setTo(event.target.value)}
                        />
                    </Field>
                    <Field
                        label={t("Steps of the analytics", "পরিসংখ্যানের ধাপ")}
                        hint={t(
                            "Used only by the analytics report",
                            "শুধু পরিসংখ্যান রিপোর্টের জন্য",
                        )}
                    >
                        <select
                            className={fieldClass}
                            value={interval}
                            onChange={(event) =>
                                setInterval(event.target.value)
                            }
                        >
                            {intervals.map((item) => (
                                <option key={item} value={item}>
                                    {names[item]}
                                </option>
                            ))}
                        </select>
                    </Field>
                </div>
                {isWrong && (
                    <p
                        role="alert"
                        className="mt-3 text-sm text-rose-700 dark:text-rose-300"
                    >
                        {t(
                            "The first day must come before the last day.",
                            "শুরুর দিন শেষের দিনের আগে হতে হবে।",
                        )}
                    </p>
                )}
            </Panel>
            {reports.length === 0 ? (
                <Empty>
                    {t(
                        "Your role cannot download any report. Ask an administrator.",
                        "আপনার ভূমিকায় কোনো রিপোর্ট ডাউনলোডের অনুমতি নেই। অ্যাডমিনকে বলুন।",
                    )}
                </Empty>
            ) : (
                <ul className="grid gap-4 md:grid-cols-2">
                    {reports.map((report) => (
                        <li key={report}>
                            <Panel
                                title={about[report][0]}
                                hint={about[report][1]}
                                className="h-full"
                            >
                                <div className="flex flex-wrap gap-2">
                                    {["csv", "pdf"].map((format) => (
                                        <Button
                                            key={format}
                                            asChild={!isWrong}
                                            disabled={isWrong}
                                            variant={
                                                format === "csv"
                                                    ? "default"
                                                    : "outline"
                                            }
                                        >
                                            {isWrong ? (
                                                format.toUpperCase()
                                            ) : (
                                                <a
                                                    href={route(
                                                        "admin.platform-reports.download",
                                                        report === "analytics"
                                                            ? {
                                                                  report,
                                                                  format,
                                                                  interval,
                                                              }
                                                            : {
                                                                  report,
                                                                  format,
                                                                  from,
                                                                  to,
                                                              },
                                                    )}
                                                    target={
                                                        format === "pdf"
                                                            ? "_blank"
                                                            : undefined
                                                    }
                                                    rel="noreferrer"
                                                >
                                                    {format.toUpperCase()}
                                                </a>
                                            )}
                                        </Button>
                                    ))}
                                </div>
                            </Panel>
                        </li>
                    ))}
                </ul>
            )}
        </AdminPage>
    );
}
