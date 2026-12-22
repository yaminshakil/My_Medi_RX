import InputError from "@/Components/input-error";
import { useAutoFocusError } from "@/lib/utils";
import { Card, Select } from "antd";
import type { BaseSelectRef } from "antd/es/select";
import { useRef } from "react";
import { useText } from "@/lib/bilingual";
import { useWord } from "@/lib/words";

const { Option } = Select;

const PatientSearchSelect = ({ patients, data, setData, errors }) => {
    const { t } = useText();
    const word = useWord();
    const selectedPatient = patients.find((p) => p.id === data.patient_id);
    const refs = {
        patient_id: useRef<BaseSelectRef | null>(null),
    };
    useAutoFocusError(errors, refs);

    return (
        <div>
            <label className="text-lg font-bold">
                {t("Select Patient", "রোগী বেছে নিন")}
            </label>
            <Select
                ref={(el) => {
                    refs.patient_id.current = el;
                }}
                allowClear
                showSearch
                style={{ width: "100%" }}
                placeholder={t(
                    "Search by name or mobile",
                    "নাম বা মোবাইল দিয়ে খুঁজুন",
                )}
                value={data.patient_id}
                onChange={(values) => setData("patient_id", values)}
                filterOption={(input, option) => {
                    const name = option?.name?.toLowerCase() || "";
                    const mobile = option?.mobile?.toLowerCase() || "";
                    return (
                        name.includes(input.toLowerCase()) ||
                        mobile.includes(input.toLowerCase())
                    );
                }}
            >
                {patients.map((p) => (
                    <Option
                        key={p.id}
                        value={p.id}
                        name={p.name}
                        mobile={p.mobile}
                    >
                        {p.name} ({p.mobile})
                    </Option>
                ))}
            </Select>
            <InputError message={errors.patient_id} className="mt-2" />
            {/* Show selected patient info */}
            {selectedPatient && (
                <Card
                    className="mt-4"
                    title={selectedPatient.name}
                    size="small"
                >
                    <p>
                        <strong>{t("ID:", "আইডি:")}</strong>{" "}
                        {selectedPatient.patient_number}
                    </p>
                    <p>
                        <strong>{t("Mobile:", "মোবাইল:")}</strong>{" "}
                        {selectedPatient.mobile}
                    </p>
                    <p>
                        <strong>{t("Gender:", "লিঙ্গ:")}</strong>{" "}
                        {word(selectedPatient.gender)}
                    </p>
                    <p>
                        <strong>{t("Blood Group:", "রক্তের গ্রুপ:")}</strong>{" "}
                        {selectedPatient.blood_group}
                    </p>
                </Card>
            )}
        </div>
    );
};

export default PatientSearchSelect;
