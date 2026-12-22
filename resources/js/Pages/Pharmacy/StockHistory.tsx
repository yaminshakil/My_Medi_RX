import { type Paginated } from "@/Components/hospital/page-header";
import { MOVEMENTS } from "@/Components/pharmacy/labels";
import MovementTable, {
    type Movement,
} from "@/Components/pharmacy/movement-table";
import { Field, PageIntro, Panel, fieldClass } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { Head, Link, router } from "@inertiajs/react";
import { History } from "lucide-react";
import { type FormEvent } from "react";

type Filters = { search?: string; type?: string; from?: string; to?: string };

export default function StockHistory({
    movements,
    filters,
}: {
    movements: Paginated<Movement>;
    filters: Filters;
}) {
    const { t } = useText();
    const title = t("Stock history", "স্টকের ইতিহাস");
    const url = route("pharmacy.stock-history");

    const search = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const chosen = [...new FormData(event.currentTarget)].filter(
            ([, value]) => value !== "",
        );
        router.get(url, Object.fromEntries(chosen), { preserveState: true });
    };

    return (
        <AppLayout breadcrumbs={[{ title, href: url }]}>
            <Head title={title} />
            <div className="grid gap-6 p-4 md:p-6">
                <PageIntro icon={History} title={title}>
                    {t(
                        "Every delivery, sale, return and correction, newest first.",
                        "প্রতিটি আগমন, বিক্রি, ফেরত ও সংশোধন; নতুনটি আগে।",
                    )}
                </PageIntro>
                <Panel>
                    <form
                        key={JSON.stringify(filters)}
                        onSubmit={search}
                        className="mb-5 grid items-end gap-3 sm:grid-cols-2 xl:grid-cols-5"
                    >
                        <Field label={t("Search", "খুঁজুন")}>
                            <input
                                name="search"
                                className={fieldClass}
                                defaultValue={filters.search}
                                placeholder={t(
                                    "Medicine, batch, supplier or invoice",
                                    "ওষুধ, ব্যাচ, সরবরাহকারী বা চালান",
                                )}
                            />
                        </Field>
                        <Field label={t("What", "কী")}>
                            <select
                                name="type"
                                className={fieldClass}
                                defaultValue={filters.type ?? ""}
                            >
                                <option value="">
                                    {t("Everything", "সব")}
                                </option>
                                {Object.entries(MOVEMENTS).map(
                                    ([type, words]) => (
                                        <option key={type} value={type}>
                                            {t(...words)}
                                        </option>
                                    ),
                                )}
                            </select>
                        </Field>
                        <Field label={t("From", "থেকে")}>
                            <input
                                name="from"
                                type="date"
                                className={fieldClass}
                                defaultValue={filters.from}
                            />
                        </Field>
                        <Field label={t("To", "পর্যন্ত")}>
                            <input
                                name="to"
                                type="date"
                                className={fieldClass}
                                defaultValue={filters.to}
                            />
                        </Field>
                        <div className="flex gap-2">
                            <Button type="submit">{t("Show", "দেখান")}</Button>
                            <Button asChild variant="outline">
                                <Link href={url}>{t("Reset", "রিসেট")}</Link>
                            </Button>
                        </div>
                    </form>
                    <MovementTable movements={movements} showMedicine />
                </Panel>
            </div>
        </AppLayout>
    );
}
