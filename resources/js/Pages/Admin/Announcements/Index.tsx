import {
    AdminPage,
    DataTable,
    Problem,
    StatusTag,
    forInput,
} from "@/Components/admin/ui";
import { Pagination } from "@/Components/pagination";
import {
    ConfirmButton,
    Empty,
    Field,
    Panel,
    fieldClass,
} from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { router, useForm } from "@inertiajs/react";
import { Megaphone } from "lucide-react";
import { type FormEvent, useRef, useState } from "react";

type Announcement = {
    id: number;
    title: string;
    title_bn: string | null;
    body: string;
    body_bn: string | null;
    level: string;
    audience: string;
    link: string | null;
    show_banner: boolean;
    send_notification: boolean;
    is_draft: boolean;
    status: string;
    starts_at: string | null;
    ends_at: string | null;
    notified_at: string | null;
    notified_count: number;
    author: string | null;
};

type Props = {
    announcements: { data: Announcement[] };
    recipients: Record<string, number>;
    levels: string[];
};

const blank = {
    title: "",
    title_bn: "",
    body: "",
    body_bn: "",
    level: "info",
    audience: "all",
    link: "",
    show_banner: true,
    send_notification: true,
    starts_at: "",
    ends_at: "",
};

export default function Index({ announcements, recipients, levels }: Props) {
    const { t, number, dateTime } = useText();
    const [editing, setEditing] = useState<Announcement | null>(null);
    const top = useRef<HTMLDivElement>(null);
    const form = useForm(blank);
    const { data, setData, errors } = form;
    const groups: Record<string, string> = {
        all: t("Everyone", "সবাই"),
        patients: t("Patients", "রোগী"),
        doctors: t("Doctors", "ডাক্তার"),
        hospitals: t("Hospitals", "হাসপাতাল"),
        pharmacies: t("Pharmacies", "ফার্মেসি"),
    };
    const levelNames: Record<string, string> = {
        info: t("Information", "তথ্য"),
        success: t("Good news", "সুখবর"),
        warning: t("Warning", "সতর্কতা"),
        critical: t("Urgent", "জরুরি"),
    };
    const start = (item: Announcement | null) => {
        setEditing(item);
        form.clearErrors();
        setData(
            item
                ? {
                      title: item.title,
                      title_bn: item.title_bn ?? "",
                      body: item.body,
                      body_bn: item.body_bn ?? "",
                      level: item.level,
                      audience: item.audience,
                      link: item.link ?? "",
                      show_banner: item.show_banner,
                      send_notification: item.send_notification,
                      starts_at: forInput(item.starts_at),
                      ends_at: forInput(item.ends_at),
                  }
                : blank,
        );
    };
    const save = (isDraft: boolean) => {
        form.transform((values) => ({ ...values, is_draft: isDraft }));
        const options = {
            preserveScroll: true,
            onSuccess: () => start(null),
        };

        if (editing) {
            form.put(route("admin.announcements.update", editing.id), options);
        } else {
            form.post(route("admin.announcements.store"), options);
        }
    };
    const submit = (event: FormEvent) => {
        event.preventDefault();
        save(false);
    };
    const wasSent = Boolean(editing?.notified_at);

    return (
        <AdminPage
            icon={Megaphone}
            title={t("Announcements and notifications", "ঘোষণা ও নোটিফিকেশন")}
            intro={t(
                "Show a banner on the site, send a notification, or both, to everyone or to one group.",
                "সবাইকে বা একটি দলকে সাইটে ব্যানার দেখান, নোটিফিকেশন পাঠান, অথবা দুটোই করুন।",
            )}
            href={route("admin.announcements.index")}
        >
            <div ref={top}>
                <Panel
                    title={
                        editing
                            ? t("Edit announcement", "ঘোষণা সম্পাদনা")
                            : t("New announcement", "নতুন ঘোষণা")
                    }
                    hint={
                        wasSent
                            ? t(
                                  "The notification was already sent. Changes appear only in the banner.",
                                  "নোটিফিকেশন আগেই পাঠানো হয়েছে। পরিবর্তন শুধু ব্যানারে দেখা যাবে।",
                              )
                            : undefined
                    }
                    action={
                        editing && (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => start(null)}
                            >
                                {t("Write a new one", "নতুন লিখুন")}
                            </Button>
                        )
                    }
                >
                    <form
                        onSubmit={submit}
                        className="grid gap-4 sm:grid-cols-2"
                    >
                        <Field label={t("Title in English", "ইংরেজি শিরোনাম")}>
                            <input
                                required
                                maxLength={150}
                                className={fieldClass}
                                value={data.title}
                                onChange={(event) =>
                                    setData("title", event.target.value)
                                }
                            />
                            <Problem>{errors.title}</Problem>
                        </Field>
                        <Field
                            label={t(
                                "Title in Bangla (optional)",
                                "বাংলা শিরোনাম (ঐচ্ছিক)",
                            )}
                        >
                            <input
                                maxLength={150}
                                className={fieldClass}
                                value={data.title_bn}
                                onChange={(event) =>
                                    setData("title_bn", event.target.value)
                                }
                            />
                            <Problem>{errors.title_bn}</Problem>
                        </Field>
                        <Field label={t("Message in English", "ইংরেজি বার্তা")}>
                            <textarea
                                required
                                rows={3}
                                maxLength={2000}
                                className={fieldClass}
                                value={data.body}
                                onChange={(event) =>
                                    setData("body", event.target.value)
                                }
                            />
                            <Problem>{errors.body}</Problem>
                        </Field>
                        <Field
                            label={t(
                                "Message in Bangla (optional)",
                                "বাংলা বার্তা (ঐচ্ছিক)",
                            )}
                        >
                            <textarea
                                rows={3}
                                maxLength={2000}
                                className={fieldClass}
                                value={data.body_bn}
                                onChange={(event) =>
                                    setData("body_bn", event.target.value)
                                }
                            />
                            <Problem>{errors.body_bn}</Problem>
                        </Field>
                        <Field label={t("Who gets it", "কারা পাবেন")}>
                            <select
                                className={fieldClass}
                                disabled={wasSent}
                                value={data.audience}
                                onChange={(event) =>
                                    setData("audience", event.target.value)
                                }
                            >
                                {Object.entries(groups).map(([key, name]) => (
                                    <option key={key} value={key}>
                                        {name} ({number(recipients[key] ?? 0)})
                                    </option>
                                ))}
                            </select>
                            <Problem>{errors.audience}</Problem>
                        </Field>
                        <Field label={t("Kind", "ধরন")}>
                            <select
                                className={fieldClass}
                                value={data.level}
                                onChange={(event) =>
                                    setData("level", event.target.value)
                                }
                            >
                                {levels.map((level) => (
                                    <option key={level} value={level}>
                                        {levelNames[level]}
                                    </option>
                                ))}
                            </select>
                            <Problem>{errors.level}</Problem>
                        </Field>
                        <Field
                            label={t("Start", "শুরু")}
                            hint={t(
                                "Leave empty to publish now.",
                                "এখনই প্রকাশ করতে খালি রাখুন।",
                            )}
                        >
                            <input
                                type="datetime-local"
                                className={fieldClass}
                                value={data.starts_at}
                                onChange={(event) =>
                                    setData("starts_at", event.target.value)
                                }
                            />
                            <Problem>{errors.starts_at}</Problem>
                        </Field>
                        <Field
                            label={t("End of the banner", "ব্যানার শেষ")}
                            hint={t(
                                "Leave empty to show it until you delete it.",
                                "মুছে না ফেলা পর্যন্ত দেখাতে খালি রাখুন।",
                            )}
                        >
                            <input
                                type="datetime-local"
                                className={fieldClass}
                                value={data.ends_at}
                                onChange={(event) =>
                                    setData("ends_at", event.target.value)
                                }
                            />
                            <Problem>{errors.ends_at}</Problem>
                        </Field>
                        <Field
                            label={t(
                                "Page to open (optional)",
                                "যে পাতা খুলবে (ঐচ্ছিক)",
                            )}
                            hint={t(
                                "A page of this site, starting with /",
                                "এই সাইটের পাতা, / দিয়ে শুরু",
                            )}
                        >
                            <input
                                maxLength={255}
                                className={fieldClass}
                                value={data.link}
                                onChange={(event) =>
                                    setData("link", event.target.value)
                                }
                            />
                            <Problem>{errors.link}</Problem>
                        </Field>
                        <fieldset className="grid content-start gap-2 text-sm text-foreground">
                            <legend className="mb-1.5 font-medium">
                                {t("How to tell them", "কীভাবে জানাবেন")}
                            </legend>
                            <label className="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    className="size-4 accent-primary"
                                    checked={data.show_banner}
                                    onChange={(event) =>
                                        setData(
                                            "show_banner",
                                            event.target.checked,
                                        )
                                    }
                                />
                                {t(
                                    "Banner at the top of the site",
                                    "সাইটের উপরে ব্যানার",
                                )}
                            </label>
                            <label className="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    className="size-4 accent-primary"
                                    disabled={wasSent}
                                    checked={data.send_notification}
                                    onChange={(event) =>
                                        setData(
                                            "send_notification",
                                            event.target.checked,
                                        )
                                    }
                                />
                                {t("Notification", "নোটিফিকেশন")}
                            </label>
                            <Problem>{errors.send_notification}</Problem>
                        </fieldset>
                        <div className="flex flex-wrap gap-2 sm:col-span-2">
                            <Button type="submit" disabled={form.processing}>
                                {data.starts_at && !editing
                                    ? t("Schedule", "সময় নির্ধারণ করুন")
                                    : t("Publish", "প্রকাশ করুন")}
                            </Button>
                            {!wasSent && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={form.processing}
                                    onClick={() => save(true)}
                                >
                                    {t("Save as draft", "খসড়া রাখুন")}
                                </Button>
                            )}
                        </div>
                    </form>
                </Panel>
            </div>
            <Panel title={t("All announcements", "সব ঘোষণা")}>
                {announcements.data.length === 0 ? (
                    <Empty>
                        {t("Nothing here yet.", "এখানে এখনো কিছু নেই।")}
                    </Empty>
                ) : (
                    <DataTable
                        heads={[
                            t("Announcement", "ঘোষণা"),
                            t("Group", "দল"),
                            t("Time", "সময়"),
                            t("Sent to", "পেয়েছেন"),
                            t("Status", "অবস্থা"),
                            "",
                        ]}
                    >
                        {announcements.data.map((item) => (
                            <tr key={item.id}>
                                <td className="min-w-52">
                                    <p className="font-medium">{item.title}</p>
                                    <p className="line-clamp-2 text-xs text-muted-foreground">
                                        {item.body}
                                    </p>
                                </td>
                                <td>{groups[item.audience]}</td>
                                <td className="whitespace-nowrap">
                                    {item.starts_at && dateTime(item.starts_at)}
                                    {item.ends_at && (
                                        <span className="block text-xs text-muted-foreground">
                                            {t("until ", "শেষ ")}
                                            {dateTime(item.ends_at)}
                                        </span>
                                    )}
                                </td>
                                <td>
                                    {item.notified_at
                                        ? number(item.notified_count)
                                        : "—"}
                                </td>
                                <td>
                                    <StatusTag status={item.status} />
                                </td>
                                <td>
                                    <div className="flex gap-2">
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() => {
                                                start(item);
                                                top.current?.scrollIntoView({
                                                    behavior: "smooth",
                                                });
                                            }}
                                        >
                                            {t("Edit", "সম্পাদনা")}
                                        </Button>
                                        <ConfirmButton
                                            question={t(
                                                "Delete it?",
                                                "মুছে ফেলবেন?",
                                            )}
                                            onConfirm={() =>
                                                router.delete(
                                                    route(
                                                        "admin.announcements.destroy",
                                                        item.id,
                                                    ),
                                                    {
                                                        preserveScroll: true,
                                                        onSuccess: () =>
                                                            editing?.id ===
                                                                item.id &&
                                                            start(null),
                                                    },
                                                )
                                            }
                                        >
                                            {t("Delete", "মুছুন")}
                                        </ConfirmButton>
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </DataTable>
                )}
                <Pagination items={announcements} />
            </Panel>
        </AdminPage>
    );
}
