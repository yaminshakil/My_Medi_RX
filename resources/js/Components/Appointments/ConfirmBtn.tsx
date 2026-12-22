import { Button } from "@/Components/ui/button";
import { LoaderCircle } from "lucide-react";
import { useText } from "@/lib/bilingual";

export default function ConfirmBtn({ handleSubmit, processing }) {
    const { t } = useText();
    return (
        <form onSubmit={handleSubmit}>
            <Button
                type="submit"
                className="w-full px-6 py-3 text-white md:w-auto"
                disabled={processing}
            >
                {processing && (
                    <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />
                )}
                {t("Confirm Appointment", "অ্যাপয়েন্টমেন্ট নিশ্চিত করুন")}
            </Button>
        </form>
    );
}
