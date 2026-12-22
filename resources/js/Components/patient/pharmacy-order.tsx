import {
    ConfirmButton,
    Empty,
    Loading,
    Notice,
    fieldClass,
} from "@/Components/patient/ui";
import { StatusTag } from "@/Components/pharmacy/labels";
import { Button } from "@/Components/ui/button";
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from "@/Components/ui/dialog";
import { useText } from "@/lib/bilingual";
import { router } from "@inertiajs/react";
import axios from "axios";
import { useEffect, useState } from "react";

export type PharmacyOrder = {
    status: string;
    cancelled_by: string | null;
    cancel_reason: string | null;
    pharmacy: { name: string; phone: string | null } | null;
};
type Pharmacy = {
    id: number;
    name: string;
    phone: string | null;
    address: string;
};

function ChoosePharmacy({
    prescription,
    onClose,
}: {
    prescription: string;
    onClose: () => void;
}) {
    const { t } = useText();
    const [search, setSearch] = useState("");
    const [pharmacies, setPharmacies] = useState<Pharmacy[] | null>(null);
    const [failed, setFailed] = useState(false);
    const [sending, setSending] = useState(false);

    useEffect(() => {
        const stop = new AbortController();
        const timer = setTimeout(() => {
            axios
                .get<Pharmacy[]>(route("patient.prescriptions.pharmacy.list"), {
                    params: { search },
                    signal: stop.signal,
                })
                .then((response) => {
                    setPharmacies(response.data);
                    setFailed(false);
                })
                .catch((error) => !axios.isCancel(error) && setFailed(true));
        }, 300);

        return () => {
            clearTimeout(timer);
            stop.abort();
        };
    }, [search]);

    const choose = (pharmacy: Pharmacy) =>
        router.post(
            route("patient.prescriptions.pharmacy.store", prescription),
            { pharmacy_id: pharmacy.id },
            {
                preserveScroll: true,
                onStart: () => setSending(true),
                onFinish: onClose,
            },
        );

    return (
        <Dialog open onOpenChange={onClose}>
            <DialogContent
                className="max-h-[90dvh] overflow-y-auto"
                aria-describedby={undefined}
            >
                <DialogHeader>
                    <DialogTitle>
                        {t("Send to a pharmacy", "ফার্মেসিতে পাঠান")}
                    </DialogTitle>
                </DialogHeader>
                <p className="text-sm text-muted-foreground">
                    {t(
                        "The pharmacy will see your name, mobile number and this prescription.",
                        "ফার্মেসি আপনার নাম, মোবাইল নম্বর ও এই প্রেসক্রিপশন দেখবে।",
                    )}
                </p>
                <input
                    className={fieldClass}
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                    aria-label={t("Search pharmacies", "ফার্মেসি খুঁজুন")}
                    placeholder={t("Name or area", "নাম বা এলাকা")}
                />
                {failed ? (
                    <Notice
                        message={{
                            kind: "bad",
                            text: t(
                                "The list did not load. Check your internet and try again.",
                                "তালিকা লোড হয়নি। ইন্টারনেট দেখে আবার চেষ্টা করুন।",
                            ),
                        }}
                    />
                ) : pharmacies === null ? (
                    <Loading />
                ) : pharmacies.length === 0 ? (
                    <Empty>
                        {t(
                            "No pharmacy found.",
                            "কোনো ফার্মেসি পাওয়া যায়নি।",
                        )}
                    </Empty>
                ) : (
                    <ul className="divide-y">
                        {pharmacies.map((pharmacy) => (
                            <li
                                key={pharmacy.id}
                                className="flex items-center justify-between gap-3 py-3"
                            >
                                <div className="min-w-0 text-sm">
                                    <p className="font-medium">
                                        {pharmacy.name}
                                    </p>
                                    <p className="text-muted-foreground">
                                        {[pharmacy.address, pharmacy.phone]
                                            .filter(Boolean)
                                            .join(" · ")}
                                    </p>
                                </div>
                                <Button
                                    size="sm"
                                    disabled={sending}
                                    onClick={() => choose(pharmacy)}
                                >
                                    {t("Send", "পাঠান")}
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </DialogContent>
        </Dialog>
    );
}

/** Where the prescription is now, and the button to send it to a pharmacy. */
export default function PharmacyOrderCell({
    prescription,
    issued,
    order,
}: {
    prescription: string;
    issued: boolean;
    order: PharmacyOrder | null;
}) {
    const { t } = useText();
    const [choosing, setChoosing] = useState(false);
    const canSend = issued && (!order || order.status === "cancelled");

    return (
        <div className="grid min-w-40 justify-items-start gap-2">
            {order && (
                <>
                    <StatusTag status={order.status} />
                    <span className="text-sm">
                        {order.pharmacy?.name}
                        {order.pharmacy?.phone && (
                            <a
                                className="block text-primary hover:underline"
                                href={`tel:${order.pharmacy.phone}`}
                            >
                                {order.pharmacy.phone}
                            </a>
                        )}
                        {order.cancelled_by === "pharmacy" && (
                            <span className="block text-muted-foreground">
                                {order.cancel_reason}
                            </span>
                        )}
                    </span>
                </>
            )}
            {canSend && (
                <Button
                    size="sm"
                    variant="outline"
                    onClick={() => setChoosing(true)}
                >
                    {t("Send to pharmacy", "ফার্মেসিতে পাঠান")}
                </Button>
            )}
            {order?.status === "received" && (
                <ConfirmButton
                    question={t("Yes, cancel", "হ্যাঁ, বাতিল")}
                    onConfirm={() =>
                        router.delete(
                            route(
                                "patient.prescriptions.pharmacy.destroy",
                                prescription,
                            ),
                            { preserveScroll: true },
                        )
                    }
                >
                    {t("Cancel order", "অর্ডার বাতিল")}
                </ConfirmButton>
            )}
            {!order && !issued && "—"}
            {choosing && (
                <ChoosePharmacy
                    prescription={prescription}
                    onClose={() => setChoosing(false)}
                />
            )}
        </div>
    );
}
