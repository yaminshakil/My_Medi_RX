import { useText } from "@/lib/bilingual";
import { cn } from "@/lib/utils";

const RED = "bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-200";
const AMBER =
    "bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200";
const GREEN =
    "bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200";
const BLUE = "bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200";

/** Status, English, Bangla, colour. A new order is stored as "received". */
const STATUSES: Record<string, [string, string, string]> = {
    received: ["Pending", "অপেক্ষমাণ", AMBER],
    processing: ["Processing", "প্রস্তুত হচ্ছে", BLUE],
    dispensed: ["Dispensed", "দেওয়া হয়েছে", GREEN],
    cancelled: ["Cancelled", "বাতিল", RED],
    draft: ["Draft", "খসড়া", AMBER],
    pending: ["Waiting for approval", "অনুমোদনের অপেক্ষায়", AMBER],
    approved: ["Approved", "অনুমোদিত", GREEN],
    verified: ["Verified", "যাচাই করা", GREEN],
    rejected: ["Needs a change", "সংশোধন দরকার", RED],
    suspended: ["Suspended", "স্থগিত", RED],
    expired: ["Expired", "মেয়াদ শেষ", RED],
    expiring: ["Expiring soon", "মেয়াদ শেষের পথে", AMBER],
    good: ["In date", "মেয়াদ আছে", GREEN],
};

export function StatusTag({ status }: { status: string }) {
    const { t } = useText();
    const [english, bangla, colour] = STATUSES[status] ?? [status, status, ""];

    return (
        <span
            className={cn(
                "inline-block rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap",
                colour,
            )}
        >
            {t(english, bangla)}
        </span>
    );
}

/** What a line in the stock history means. */
export const MOVEMENTS: Record<string, [string, string]> = {
    opening: ["Opening stock", "শুরুর স্টক"],
    purchase: ["Received from supplier", "সরবরাহকারীর কাছ থেকে এসেছে"],
    dispensed: ["Dispensed", "রোগীকে দেওয়া হয়েছে"],
    correction: ["Count correction", "গণনা সংশোধন"],
    import: ["CSV import", "CSV আমদানি"],
    customer_return: ["Returned by customer", "ক্রেতা ফেরত দিয়েছে"],
    supplier_return: ["Returned to supplier", "সরবরাহকারীকে ফেরত"],
    damaged: ["Damaged", "নষ্ট হয়েছে"],
    expired: ["Expired and removed", "মেয়াদ শেষে সরানো"],
    batch_edit: ["Batch details changed", "ব্যাচের তথ্য বদলানো"],
};

export const LICENCE_TYPES: [string, string, string][] = [
    ["drug_license", "Drug licence", "ড্রাগ লাইসেন্স"],
    ["trade_license", "Trade licence", "ট্রেড লাইসেন্স"],
    ["other", "Other", "অন্যান্য"],
];

export function useLicenceType() {
    const { t } = useText();

    return (value: string | null) => {
        const known = LICENCE_TYPES.find(([key]) => key === value);

        return known ? t(known[1], known[2]) : (value ?? "");
    };
}

export const DOSAGE_FORMS: [string, string, string][] = [
    ["tablet", "Tablet", "ট্যাবলেট"],
    ["capsule", "Capsule", "ক্যাপসুল"],
    ["syrup", "Syrup", "সিরাপ"],
    ["suspension", "Suspension", "সাসপেনশন"],
    ["injection", "Injection", "ইনজেকশন"],
    ["drops", "Drops", "ড্রপ"],
    ["cream", "Cream or ointment", "ক্রিম বা মলম"],
    ["inhaler", "Inhaler", "ইনহেলার"],
    ["suppository", "Suppository", "সাপোজিটরি"],
    ["sachet", "Powder or sachet", "পাউডার বা স্যাশে"],
    ["other", "Other", "অন্যান্য"],
];

export function useDosageForm() {
    const { t } = useText();

    return (value: string | null) => {
        const known = DOSAGE_FORMS.find(
            ([key]) => key === value?.toLowerCase(),
        );

        return known ? t(known[1], known[2]) : (value ?? "");
    };
}
