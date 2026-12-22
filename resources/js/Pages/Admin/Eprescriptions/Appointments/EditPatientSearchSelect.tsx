import { Card } from "antd";
import { useText } from "@/lib/bilingual";
import { useWord } from "@/lib/words";

const PatientSearchSelect = ({ patient }) => {
    const { t } = useText();
    const word = useWord();
    return (
        <div>
            <label className="text-lg font-bold">
                {t("Patient Info", "রোগীর তথ্য")}
            </label>
            {/* Show selected patient info */}
            {patient && (
                <Card className="mt-4" title={patient.name} size="small">
                    <p>
                        <strong>{t("ID:", "আইডি:")}</strong>{" "}
                        {patient.patient_number}
                    </p>
                    <p>
                        <strong>{t("Mobile:", "মোবাইল:")}</strong>{" "}
                        {patient.mobile}
                    </p>
                    <p>
                        <strong>{t("Gender:", "লিঙ্গ:")}</strong>{" "}
                        {word(patient.gender)}
                    </p>
                    <p>
                        <strong>{t("Blood Group:", "রক্তের গ্রুপ:")}</strong>{" "}
                        {patient.blood_group}
                    </p>
                </Card>
            )}
        </div>
    );
};

export default PatientSearchSelect;
