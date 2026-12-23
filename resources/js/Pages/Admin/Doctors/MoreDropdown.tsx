import { Button } from "@/Components/ui/button";
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from "@/Components/ui/dropdown-menu";
import { useText } from "@/lib/bilingual";
import { router } from "@inertiajs/react";
import {
    EllipsisVertical,
    Eye,
    Pencil,
    Power,
    Star,
    Trash2,
} from "lucide-react";

interface DoctorSummary {
    uuid: string;
    featured: boolean;
    active: boolean;
}

interface DoctorMoreDropdownProps {
    doctor: DoctorSummary;
    canManage: boolean;
    canEdit: boolean;
    canDelete: boolean;
    onEdit: () => void;
    onDelete: () => void;
}

export default function DoctorMoreDropdown({
    doctor,
    canManage,
    canEdit,
    canDelete,
    onEdit,
    onDelete,
}: DoctorMoreDropdownProps) {
    const { t } = useText();

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button type="button">
                    <EllipsisVertical />
                    {t("More", "আরও")}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-52">
                <DropdownMenuItem
                    onSelect={() =>
                        router.get(route("doctors.show", doctor.uuid))
                    }
                >
                    <Eye />
                    {t("View Details", "বিস্তারিত দেখুন")}
                </DropdownMenuItem>
                {canEdit && (
                    <DropdownMenuItem onSelect={onEdit}>
                        <Pencil />
                        {t("Edit", "সম্পাদনা")}
                    </DropdownMenuItem>
                )}
                {canManage && (
                    <>
                        <DropdownMenuItem
                            onSelect={() =>
                                router.post(
                                    route(
                                        "doctors.toggleFeatured",
                                        doctor.uuid,
                                    ),
                                )
                            }
                        >
                            <Star />
                            {doctor.featured
                                ? t("Mark as Non Featured", "ফিচার্ড থেকে সরান")
                                : t("Mark as Featured", "ফিচার্ড করুন")}
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            onSelect={() =>
                                router.post(
                                    route("doctors.toggleActive", doctor.uuid),
                                )
                            }
                        >
                            <Power />
                            {doctor.active
                                ? t("Mark as Inactive", "নিষ্ক্রিয় করুন")
                                : t("Mark as Active", "সক্রিয় করুন")}
                        </DropdownMenuItem>
                    </>
                )}
                {canDelete && (
                    <>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem
                            className="text-red-700 focus:text-red-700 dark:text-red-300 dark:focus:text-red-300 [&_svg]:text-current!"
                            onSelect={onDelete}
                        >
                            <Trash2 />
                            {t("Delete", "মুছুন")}
                        </DropdownMenuItem>
                    </>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
