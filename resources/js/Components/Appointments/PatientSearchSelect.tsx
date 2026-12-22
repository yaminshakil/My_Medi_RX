import { Card, Select } from "antd";
import { useEffect, useState } from "react";
import { useText } from "@/lib/bilingual";

const { Option } = Select;

const PatientSearchSelect = ({ patients, data, setData }) => {
    const { t } = useText();
    const [patientId, setPatientId] = useState(undefined);

    useEffect(() => {
        if (data?.patient_id) {
            setPatientId(String(data.patient_id)); // always string
        }
    }, [data?.patient_id, patients]);

    const selectedPatient = patients.find(
        (p) => String(p.id) === String(patientId),
    );

    return (
        <div>
            <label className="text-lg font-bold">
                {t("Select Patient", "রোগী বেছে নিন")}
            </label>
            <Select
                allowClear
                showSearch
                style={{ width: "100%" }}
                placeholder={t(
                    "Search by name or mobile",
                    "নাম বা মোবাইল দিয়ে খুঁজুন",
                )}
                value={patientId}
                onChange={(value) => {
                    setPatientId(value);
                    setData("patient_id", value);
                }}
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
                        key={String(p.id)}
                        value={String(p.id)}
                        name={p.name}
                        mobile={p.mobile}
                    >
                        {p.name} ({p.mobile})
                    </Option>
                ))}
            </Select>

            {selectedPatient && (
                <Card
                    className="mt-4 border border-[var(--base-color)]"
                    title={selectedPatient.name}
                    extra={
                        <span className="-mr-3 rounded-l-md bg-[var(--base-color)] p-2 text-lg text-white capitalize shadow">
                            {selectedPatient.relationship}
                        </span>
                    }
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
                        <strong>{t("Email:", "ইমেইল:")}</strong>{" "}
                        {selectedPatient.email}
                    </p>
                    <p>
                        <strong>{t("Gender:", "লিঙ্গ:")}</strong>{" "}
                        {selectedPatient.gender}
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
