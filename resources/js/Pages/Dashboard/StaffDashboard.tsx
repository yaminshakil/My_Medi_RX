import { AdminPage } from "@/Components/admin/ui";
import { Empty } from "@/Components/patient/ui";
import { useText } from "@/lib/bilingual";
import { Link } from "@inertiajs/react";
import { ChevronRight, LayoutGrid } from "lucide-react";

export default function StaffDashboard({
    tasks,
}: {
    tasks: { href: string; title: string }[];
}) {
    const { t } = useText();

    return (
        <AdminPage
            icon={LayoutGrid}
            title={t("My work", "আমার কাজ")}
            intro={t(
                "The parts of MediRx an administrator opened for you.",
                "MediRx-এর যে অংশগুলো অ্যাডমিন আপনার জন্য খুলে দিয়েছেন।",
            )}
            href={route("dashboard")}
        >
            {tasks.length === 0 ? (
                <Empty>
                    {t(
                        "Your account has no task yet. Ask an administrator to give your role permissions.",
                        "আপনার অ্যাকাউন্টে এখনো কোনো কাজ দেওয়া হয়নি। অ্যাডমিনকে আপনার ভূমিকায় অনুমতি দিতে বলুন।",
                    )}
                </Empty>
            ) : (
                <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {tasks.map((task) => (
                        <li key={task.href}>
                            <Link
                                href={task.href}
                                className="flex items-center justify-between gap-3 rounded-xl border bg-card p-5 font-medium text-foreground hover:border-primary"
                            >
                                {task.title}
                                <ChevronRight
                                    className="size-5 text-muted-foreground"
                                    aria-hidden="true"
                                />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </AdminPage>
    );
}
