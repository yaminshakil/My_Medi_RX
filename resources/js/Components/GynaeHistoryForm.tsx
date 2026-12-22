import { useText } from "@/lib/bilingual";

export default function GynaeHistoryForm({ data, setData }) {
    const { t } = useText();
    return (
        <form className="space-y-4">
            <fieldset className="mb-4 border border-solid border-gray-300 p-3">
                <legend>
                    {t(
                        "Add patient's gynaecological history",
                        "রোগীর স্ত্রীরোগ সংক্রান্ত ইতিহাস লিখুন",
                    )}
                </legend>

                {/* Marriage Details */}
                <div className="mb-4">
                    <h4 className="mb-2 font-semibold text-lime-700">
                        {t("Marriage Details", "বিবাহের তথ্য")}
                    </h4>
                    <div className="grid grid-cols-2 gap-4">
                        <div>
                            <label className="block">
                                {t("Marital Status", "বৈবাহিক অবস্থা")}
                            </label>
                            <select
                                value={
                                    data?.gynae_history?.marital_status || ""
                                }
                                onChange={(e) =>
                                    setData("gynae_history", {
                                        ...data.gynae_history,
                                        marital_status: e.target.value,
                                    })
                                }
                                className="focus:ring-opacity-50 w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200"
                            >
                                <option value="">
                                    {t("Select", "বেছে নিন")}
                                </option>
                                <option value="Married">
                                    {t("Married", "বিবাহিত")}
                                </option>
                                <option value="Unmarried">
                                    {t("Unmarried", "অবিবাহিত")}
                                </option>
                                <option value="Widow">
                                    {t("Widow", "বিধবা")}
                                </option>
                                <option value="Divorced">
                                    {t("Divorced", "তালাকপ্রাপ্ত")}
                                </option>
                            </select>
                        </div>
                        <div>
                            <label className="block">
                                {t("Marriage Duration", "বিবাহিত জীবন")}
                            </label>
                            <input
                                type="text"
                                value={
                                    data?.gynae_history?.marriage_duration || ""
                                }
                                onChange={(e) =>
                                    setData("gynae_history", {
                                        ...data.gynae_history,
                                        marriage_duration: e.target.value,
                                    })
                                }
                                className="focus:ring-opacity-50 w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200"
                                placeholder={t("e.g. 5 years", "যেমন ৫ বছর")}
                            />
                        </div>
                        <div>
                            <label className="block">
                                {t("Consanguinity", "রক্তের সম্পর্কে বিবাহ")}
                            </label>
                            <select
                                value={data?.gynae_history?.consanguinity || ""}
                                onChange={(e) =>
                                    setData("gynae_history", {
                                        ...data.gynae_history,
                                        consanguinity: e.target.value,
                                    })
                                }
                                className="focus:ring-opacity-50 w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200"
                            >
                                <option value="">
                                    {t("Select", "বেছে নিন")}
                                </option>
                                <option value="Yes">{t("Yes", "হ্যাঁ")}</option>
                                <option value="No">{t("No", "না")}</option>
                            </select>
                        </div>
                    </div>
                </div>

                {/* Menstrual History */}
                <div className="mb-4">
                    <h4 className="mb-2 font-semibold text-lime-700">
                        {t("Menstrual History", "মাসিকের ইতিহাস")}
                    </h4>
                    <div className="grid grid-cols-2 gap-4">
                        <div>
                            <label className="block">
                                {t("Menarche Age", "প্রথম মাসিকের বয়স")}
                            </label>
                            <input
                                type="text"
                                value={data?.gynae_history?.menarche_age || ""}
                                onChange={(e) =>
                                    setData("gynae_history", {
                                        ...data.gynae_history,
                                        menarche_age: e.target.value,
                                    })
                                }
                                className="focus:ring-opacity-50 w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200"
                            />
                        </div>
                        <div>
                            <label className="block">
                                {t(
                                    "Last Menstrual Period (LMP)",
                                    "শেষ মাসিকের তারিখ",
                                )}
                            </label>
                            <input
                                type="date"
                                value={data?.gynae_history?.lmp || ""}
                                onChange={(e) =>
                                    setData("gynae_history", {
                                        ...data.gynae_history,
                                        lmp: e.target.value,
                                    })
                                }
                                className="focus:ring-opacity-50 w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200"
                            />
                        </div>
                        <div>
                            <label className="block">
                                {t("Cycle", "চক্র")}
                            </label>
                            <input
                                type="text"
                                value={data?.gynae_history?.cycle || ""}
                                onChange={(e) =>
                                    setData("gynae_history", {
                                        ...data.gynae_history,
                                        cycle: e.target.value,
                                    })
                                }
                                className="focus:ring-opacity-50 w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200"
                                placeholder={t("e.g. 28 days", "যেমন ২৮ দিন")}
                            />
                        </div>
                        <div>
                            <label className="block">
                                {t("Flow", "রক্তস্রাব")}
                            </label>
                            <input
                                type="text"
                                value={data?.gynae_history?.flow || ""}
                                onChange={(e) =>
                                    setData("gynae_history", {
                                        ...data.gynae_history,
                                        flow: e.target.value,
                                    })
                                }
                                className="focus:ring-opacity-50 w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200"
                                placeholder={t(
                                    "Normal/Heavy",
                                    "স্বাভাবিক/বেশি",
                                )}
                            />
                        </div>
                        <div className="flex items-center">
                            <input
                                type="checkbox"
                                checked={
                                    data?.gynae_history?.dysmenorrhea || false
                                }
                                onChange={(e) =>
                                    setData("gynae_history", {
                                        ...data.gynae_history,
                                        dysmenorrhea: e.target.checked,
                                    })
                                }
                                className="mr-2"
                            />
                            <label className="block">
                                {t("Dysmenorrhea", "মাসিকে ব্যথা")}
                            </label>
                        </div>
                        <div className="flex items-center">
                            <input
                                type="checkbox"
                                checked={
                                    data?.gynae_history?.contraceptive_use ||
                                    false
                                }
                                onChange={(e) =>
                                    setData("gynae_history", {
                                        ...data.gynae_history,
                                        contraceptive_use: e.target.checked,
                                    })
                                }
                                className="mr-2"
                            />
                            <label className="block">
                                {t(
                                    "Contraceptive Use",
                                    "জন্মনিয়ন্ত্রণ ব্যবহার",
                                )}
                            </label>
                        </div>
                    </div>
                </div>

                {/* Obstetrical History */}
                <div className="mb-4">
                    <h4 className="mb-2 font-semibold text-lime-700">
                        {t("Obstetrical History", "গর্ভধারণের ইতিহাস")}
                    </h4>
                    <div className="grid grid-cols-2 gap-4">
                        <div>
                            <label className="block">
                                {t("Gravida", "মোট গর্ভধারণ")}
                            </label>
                            <input
                                type="number"
                                value={data?.gynae_history?.gravida || ""}
                                onChange={(e) =>
                                    setData("gynae_history", {
                                        ...data.gynae_history,
                                        gravida: e.target.value,
                                    })
                                }
                                className="focus:ring-opacity-50 w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200"
                            />
                        </div>
                        <div>
                            <label className="block">
                                {t("Para", "মোট প্রসব")}
                            </label>
                            <input
                                type="number"
                                value={data?.gynae_history?.para || ""}
                                onChange={(e) =>
                                    setData("gynae_history", {
                                        ...data.gynae_history,
                                        para: e.target.value,
                                    })
                                }
                                className="focus:ring-opacity-50 w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200"
                            />
                        </div>
                        <div>
                            <label className="block">
                                {t("Abortion", "গর্ভপাত")}
                            </label>
                            <input
                                type="number"
                                value={data?.gynae_history?.abortion || ""}
                                onChange={(e) =>
                                    setData("gynae_history", {
                                        ...data.gynae_history,
                                        abortion: e.target.value,
                                    })
                                }
                                className="focus:ring-opacity-50 w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200"
                            />
                        </div>
                        <div>
                            <label className="block">
                                {t("Living Children", "জীবিত সন্তান")}
                            </label>
                            <input
                                type="number"
                                value={
                                    data?.gynae_history?.living_children || ""
                                }
                                onChange={(e) =>
                                    setData("gynae_history", {
                                        ...data.gynae_history,
                                        living_children: e.target.value,
                                    })
                                }
                                className="focus:ring-opacity-50 w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200"
                            />
                        </div>
                    </div>
                </div>

                {/* Current Pregnancy */}
                <div>
                    <h3 className="mb-2 text-lg font-semibold text-lime-700">
                        {t("Current Pregnancy", "বর্তমান গর্ভাবস্থা")}
                    </h3>
                    <div className="grid grid-cols-2 gap-3">
                        <div>
                            <label className="text-sm font-medium">
                                {t("EDD", "প্রসবের সম্ভাব্য তারিখ")}
                            </label>
                            <input
                                type="date"
                                value={data?.gynae_history?.edd || ""}
                                onChange={(e) =>
                                    setData("gynae_history", {
                                        ...data.gynae_history,
                                        edd: e.target.value,
                                    })
                                }
                                className="w-full rounded border p-2"
                            />
                        </div>
                        <div>
                            <label className="text-sm font-medium">
                                {t("Antenatal Checkups", "গর্ভকালীন চেকআপ")}
                            </label>
                            <select
                                value={data?.gynae_history?.anc || ""}
                                onChange={(e) =>
                                    setData("gynae_history", {
                                        ...data.gynae_history,
                                        anc: e.target.value,
                                    })
                                }
                                className="w-full rounded border p-2"
                            >
                                <option value="">
                                    {t("Select", "বেছে নিন")}
                                </option>
                                <option value="Regular">
                                    {t("Regular", "নিয়মিত")}
                                </option>
                                <option value="Irregular">
                                    {t("Irregular", "অনিয়মিত")}
                                </option>
                            </select>
                        </div>
                    </div>
                </div>

                {/* Other History */}
                <div className="mt-4">
                    <label className="block">
                        {t("Other Notes", "অন্যান্য নোট")}
                    </label>
                    <textarea
                        value={data?.gynae_history?.other_history || ""}
                        onChange={(e) =>
                            setData("gynae_history", {
                                ...data.gynae_history,
                                other_history: e.target.value,
                            })
                        }
                        className="focus:ring-opacity-50 w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200"
                        rows="3"
                    ></textarea>
                </div>
            </fieldset>
        </form>
    );
}
