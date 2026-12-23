import { AdminPage } from "@/Components/admin/ui";
import { Empty } from "@/Components/patient/ui";
import { useText } from "@/lib/bilingual";
import { Building2 } from "lucide-react";

/** Shown to a receptionist or nurse while their hospital is not open yet. */
export default function HospitalStaffDashboard({
    hospital,
}: {
    hospital: string | null;
}) {
    const { t } = useText();

    return (
        <AdminPage
            icon={Building2}
            title={hospital ?? t("My work", "আমার কাজ")}
            intro={t("Your place of work", "আপনার কর্মস্থল")}
            href={route("dashboard")}
        >
            <Empty>
                {hospital
                    ? t(
                          "Your hospital is waiting for approval. The queue and appointments open after that.",
                          "আপনার হাসপাতাল অনুমোদনের অপেক্ষায় আছে। অনুমোদনের পর সিরিয়াল ও অ্যাপয়েন্টমেন্ট খুলবে।",
                      )
                    : t(
                          "Your account is not linked to a hospital. Ask your hospital to add you again.",
                          "আপনার অ্যাকাউন্ট কোনো হাসপাতালের সঙ্গে যুক্ত নেই। হাসপাতালকে আবার যোগ করতে বলুন।",
                      )}
            </Empty>
        </AdminPage>
    );
}
