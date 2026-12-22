export type PrescribedMedicine = {
    medicine_id: number | null;
    brand_name: string;
    generic_name: string;
    type: string;
    strength: string;
    dosage: string;
    duration: string;
    meal_time: string;
    advice: string;
};

export const emptyMedicine: PrescribedMedicine = {
    medicine_id: null,
    brand_name: "",
    generic_name: "",
    type: "",
    strength: "",
    dosage: "",
    duration: "",
    meal_time: "",
    advice: "",
};

/** Saved in English; the printed prescription (eprescriptions/pdf.blade.php) turns the same words into Bangla. */
export const MEAL_TIMES: [string, string][] = [
    ["Before Meal", "খাবারের আগে"],
    ["After Meal", "খাবারের পরে"],
    ["With Meal", "খাবারের সঙ্গে"],
    ["Empty Stomach", "খালি পেটে"],
    ["At Bedtime", "ঘুমানোর আগে"],
    ["Any Time", "যেকোনো সময়"],
    ["As Needed", "প্রয়োজন হলে"],
];

export function mealTime(
    value: string | null,
    t: (english: string, bangla: string) => string,
): string {
    const known = MEAL_TIMES.find(
        ([english]) => english.toLowerCase() === value?.toLowerCase(),
    );

    return known ? t(...known) : (value ?? "");
}

/** Shows a saved duration such as "7 days" in Bangla, as the printed prescription does. */
export function howLong(value: string | null, isBangla: boolean): string {
    if (!isBangla || !value) {
        return value ?? "";
    }

    return value
        .replace(/\bdays?\b/i, "দিন")
        .replace(/\bweeks?\b/i, "সপ্তাহ")
        .replace(/\bmonths?\b/i, "মাস")
        .replace(/\bcontinue\b/i, "চলবে")
        .replace(/[0-9]/g, (digit) => "০১২৩৪৫৬৭৮৯"[Number(digit)]);
}
