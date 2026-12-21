import { type Text } from "@/lib/bilingual";
import axios, { type AxiosRequestConfig } from "axios";

const LOCKED = 423;
const TOO_MANY = 429;

const api = axios.create({ headers: { Accept: "application/json" } });

api.interceptors.response.use(undefined, (error) => {
    // The records lock closed while this page was open: opening it again asks to unlock.
    if (error.response?.status === LOCKED) {
        window.location.reload();
    }

    return Promise.reject(error);
});

/** Reads or changes the signed-in patient's own data. */
export async function patientData<T>(
    path: string,
    config: AxiosRequestConfig = {},
): Promise<T> {
    const response = await api.request<T>({
        url: `/patient/data/${path}`,
        ...config,
    });

    return response.data;
}

export function send<T = { message: string }>(
    path: string,
    data: unknown = {},
    method: "post" | "put" | "delete" = "post",
): Promise<T> {
    return patientData<T>(path, { method, data });
}

/** What to tell the patient. The server explains itself in English only. */
export function problem(error: unknown, text: Text, fallback: string): string {
    if (!axios.isAxiosError(error)) {
        return fallback;
    }

    if (!error.response) {
        return text.t(
            "No internet connection. Check it and try again.",
            "ইন্টারনেট সংযোগ নেই। সংযোগ দেখে আবার চেষ্টা করুন।",
        );
    }

    if (error.response.status === TOO_MANY) {
        return text.t(
            "Too many tries. Wait a minute and try again.",
            "অনেকবার চেষ্টা হয়েছে। এক মিনিট পরে আবার চেষ্টা করুন।",
        );
    }

    if (text.isBangla || error.response.status >= 500) {
        return fallback;
    }

    const { errors, message } = error.response.data ?? {};
    const first = Object.values(errors ?? {}).flat()[0];

    return String(first ?? message ?? fallback);
}
