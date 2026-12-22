/** Why a prescription was flagged. */
export const flagRules: Record<string, [english: string, bangla: string]> = {
    controlled_medicine: [
        "Medicine that is often misused",
        "অপব্যবহার হয় এমন ওষুধ",
    ],
    repeat_controlled: [
        "Same medicine from several doctors",
        "একাধিক ডাক্তার থেকে একই ওষুধ",
    ],
    many_medicines: ["Very many medicines", "অনেক বেশি ওষুধ"],
    duplicate_medicine: ["Medicine written twice", "একই ওষুধ দুইবার"],
    unverified_doctor: ["Doctor not approved", "ডাক্তার অনুমোদিত নন"],
    busy_day: ["Very many prescriptions in a day", "এক দিনে অনেক প্রেসক্রিপশন"],
    manual: ["Marked by staff", "স্টাফ চিহ্নিত করেছেন"],
};
