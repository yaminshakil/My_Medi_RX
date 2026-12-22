/** Names of the documents a doctor sends for approval. */
export const documentTypes: Record<string, [english: string, bangla: string]> =
    {
        bmdc_certificate: ["BMDC certificate", "BMDC সনদ"],
        degree_certificate: ["Degree certificate", "ডিগ্রির সনদ"],
        national_id: ["National ID", "জাতীয় পরিচয়পত্র"],
        other: ["Other document", "অন্যান্য কাগজ"],
    };
