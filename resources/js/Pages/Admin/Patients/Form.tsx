import FormFooter from "@/Components/Form/FormFooter";
import InputError from "@/Components/input-error";
import LogoCropper from "@/Components/LogoCropper";
import { Input } from "@/Components/ui/input";
import { Label } from "@/Components/ui/label";
import { Textarea } from "@/Components/ui/textarea";
import { router } from "@inertiajs/react";
import { Select } from "antd";
import { useText } from "@/lib/bilingual";

export default function Form({
    data,
    setData,
    handleSubmit,
    processing,
    errors,
    submitTitle,
    initialImage,
}) {
    const { t } = useText();
    const bloodgroup = [
        { value: "A+", label: "A+" },
        { value: "A-", label: "A-" },
        { value: "B+", label: "B+" },
        { value: "B-", label: "B-" },
        { value: "AB+", label: "AB+" },
        { value: "AB-", label: "AB-" },
        { value: "O+", label: "O+" },
        { value: "O-", label: "O-" },
    ];

    const options = [
        { label: t("Male", "পুরুষ"), value: "male" },
        { label: t("Female", "মহিলা"), value: "female" },
        { label: t("Other", "অন্যান্য"), value: "other" },
    ];

    const maritalstatusoptions = [
        { label: t("Single", "অবিবাহিত"), value: "single" },
        { label: t("Married", "বিবাহিত"), value: "married" },
        { label: t("Divorced", "তালাকপ্রাপ্ত"), value: "divorced" },
        { label: t("Widowed", "বিধবা/বিপত্নীক"), value: "widowed" },
    ];

    const onHandleChange = (event) => {
        setData(
            event.target.name,
            event.target.type === "checkbox"
                ? event.target.checked
                : event.target.value,
        );
    };

    const handleCancel = () => {
        router.visit(route("patients.index"));
    };

    const calculateAge = (dob: string): number => {
        if (!dob) return 0;

        const birthDate = new Date(dob);
        const today = new Date();

        if (birthDate > today) return 0;

        let age = today.getFullYear() - birthDate.getFullYear();

        const monthDiff = today.getMonth() - birthDate.getMonth();

        if (
            monthDiff < 0 ||
            (monthDiff === 0 && today.getDate() < birthDate.getDate())
        ) {
            age--;
        }

        return age;
    };

    return (
        <form
            role="form"
            onSubmit={handleSubmit}
            className="flex w-full flex-col gap-4 border p-4 shadow-md sm:rounded-lg"
        >
            <div className="grid w-full grid-cols-1 gap-6 md:grid-cols-3">
                <h1 className="col-span-1 text-left text-xl font-extrabold md:col-span-3">
                    {t("Profile", "প্রোফাইল")}
                </h1>
                {/* Left Column - Profile Image */}
                <div className="flex flex-col items-center gap-4 rounded-lg border p-4">
                    <Label htmlFor="profile_image">
                        {t("Profile Image", "প্রোফাইলের ছবি")}
                    </Label>
                    <LogoCropper
                        data={data}
                        setData={setData}
                        field="profile_image"
                        initialImage={initialImage}
                    />
                    <InputError
                        message={errors.profile_image}
                        className="mt-2"
                    />
                </div>
                {/* Middle Column - Basic Info */}
                <div className="flex flex-col gap-4 rounded-lg border p-4">
                    <div>
                        <Label className="block text-sm font-medium text-gray-700 after:text-red-500 after:content-['*']">
                            {t("Name", "নাম")}
                        </Label>
                        <Input
                            type="text"
                            name="name"
                            placeholder={t("Name", "নাম")}
                            value={data.name}
                            onChange={onHandleChange}
                            className="w-full border p-2"
                            required={true}
                            disabled={processing}
                        />
                        {data.name == "" && (
                            <InputError
                                className="mt-2 text-red-700"
                                message={errors.name}
                            />
                        )}
                    </div>
                    <div>
                        <Label className="block text-sm font-medium text-gray-700 after:text-red-500 after:content-['*']">
                            {t("Phone", "ফোন")}
                        </Label>
                        <Input
                            type="text"
                            name="phone"
                            placeholder={t("Phone", "ফোন")}
                            value={data.phone}
                            onChange={onHandleChange}
                            className="w-full border p-2"
                            required={true}
                            disabled={processing}
                        />
                        {data.phone == "" && (
                            <InputError
                                className="mt-2 text-red-700"
                                message={errors.phone}
                            />
                        )}
                    </div>

                    <div>
                        <Label className="block text-sm font-medium text-gray-700 after:text-red-500 after:content-['*']">
                            {t("Email", "ইমেইল")}
                        </Label>
                        <Input
                            type="text"
                            name="email"
                            placeholder={t("Email", "ইমেইল")}
                            value={data.email}
                            onChange={onHandleChange}
                            className="w-full border p-2"
                            required={true}
                            disabled={processing}
                        />
                        {data.email == "" && (
                            <InputError
                                className="mt-2 text-red-700"
                                message={errors.email}
                            />
                        )}
                    </div>

                    <div>
                        <Label className="block text-sm font-medium text-gray-700 after:text-red-500 after:content-['*']">
                            {t("Gender", "লিঙ্গ")}
                        </Label>
                        <Select
                            placeholder={t("Select Gender", "লিঙ্গ বেছে নিন")}
                            showSearch
                            optionFilterProp="label"
                            disabled={processing}
                            value={data.gender || undefined}
                            onChange={(value) => setData("gender", value)}
                            className="basic-single m-0 h-10 w-full"
                            options={options}
                        />
                        {data.gender == "" && (
                            <InputError
                                className="mt-2 text-red-700"
                                message={errors.gender}
                            />
                        )}
                    </div>

                    <div>
                        <Label className="block text-sm font-medium text-gray-700">
                            {t("Blood Group", "রক্তের গ্রুপ")}
                        </Label>
                        <Select
                            placeholder={t(
                                "Select Blood Group",
                                "রক্তের গ্রুপ বেছে নিন",
                            )}
                            optionFilterProp="label"
                            disabled={processing}
                            value={data.blood_group || undefined}
                            onChange={(value) => setData("blood_group", value)}
                            className="basic-single m-0 h-10 w-full"
                            options={bloodgroup}
                        />
                        {data.blood_group == "" && (
                            <InputError
                                className="mt-2 text-red-700"
                                message={errors.blood_group}
                            />
                        )}
                    </div>
                </div>

                {/* Right Column - Professional Info */}
                <div className="flex flex-col gap-4 rounded-lg border p-4">
                    <div>
                        <Label className="block text-sm font-medium text-gray-700">
                            {t("Marital status", "বৈবাহিক অবস্থা")}
                        </Label>
                        <Select
                            placeholder={t(
                                "Select Marital status",
                                "বৈবাহিক অবস্থা বেছে নিন",
                            )}
                            optionFilterProp="label"
                            disabled={processing}
                            value={data.marital_status || undefined}
                            onChange={(value) =>
                                setData("marital_status", value)
                            }
                            className="basic-single m-0 h-10 w-full"
                            options={maritalstatusoptions}
                        />
                        <InputError
                            className="mt-2 text-red-700"
                            message={errors.marital_status}
                        />
                    </div>

                    <div>
                        <Label className="block text-sm font-medium text-gray-700">
                            {t("Address", "ঠিকানা")}
                        </Label>
                        <Textarea
                            name="address"
                            className="mt-1 w-full rounded-lg border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500"
                            placeholder={t("Address", "ঠিকানা")}
                            rows="3"
                            value={data.address}
                            onChange={(e) => setData("address", e.target.value)}
                        ></Textarea>
                        <InputError
                            className="mt-2 text-red-700"
                            message={errors.address}
                        />
                    </div>
                    <div>
                        <Label className="block text-sm font-medium text-gray-700">
                            {t("City", "শহর")}
                        </Label>
                        <Input
                            type="text"
                            name="city"
                            className="mt-1 w-full rounded-lg border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500"
                            placeholder={t("City", "শহর")}
                            value={data.city}
                            onChange={onHandleChange}
                            disabled={processing}
                        />
                        <InputError
                            className="mt-2 text-red-700"
                            message={errors.city}
                        />
                    </div>

                    <div>
                        <Label
                            htmlFor="date_of_birth"
                            className="after:text-red-500 after:content-['*']"
                        >
                            {t("Date of Birth", "জন্ম তারিখ")}
                        </Label>
                        <Input
                            id="date_of_birth"
                            type="date"
                            required={true}
                            onChange={(e) => {
                                const dob = e.target.value;
                                setData((prev) => ({
                                    ...prev,
                                    date_of_birth: dob,
                                    age: calculateAge(dob),
                                }));
                            }}
                            value={data.date_of_birth}
                            name="date_of_birth"
                            className="w-full bg-white sm:w-auto"
                            disabled={processing}
                        />

                        <InputError
                            className="mt-2 text-red-700"
                            message={errors.date_of_birth}
                        />
                    </div>
                    <div>
                        <Label
                            htmlFor="age"
                            className="after:text-red-500 after:content-['*']"
                        >
                            {t("Age", "বয়স")}
                        </Label>
                        <Input
                            id="age"
                            type="text"
                            required={true}
                            onChange={(e) => {
                                setData("age", parseInt(e.target.value) || 0);
                            }}
                            value={data.age}
                            name="age"
                            className="w-full bg-white sm:w-auto"
                            disabled={processing}
                        />

                        <InputError
                            className="mt-2 text-red-700"
                            message={errors.age}
                        />
                    </div>
                </div>
            </div>

            <FormFooter
                handleCancel={handleCancel}
                processing={processing}
                submitTitle={submitTitle}
            />
        </form>
    );
}
