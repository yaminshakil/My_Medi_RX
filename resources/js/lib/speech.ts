import { useCallback, useEffect, useRef, useState } from "react";

type SpeechEvent = {
    results: ArrayLike<ArrayLike<{ transcript: string }>>;
};

type Recognizer = {
    lang: string;
    interimResults: boolean;
    continuous: boolean;
    onresult: (event: SpeechEvent) => void;
    onerror: (event: { error: string }) => void;
    onend: () => void;
    start: () => void;
    stop: () => void;
    abort: () => void;
};

export type SpokenLanguage = "en-US" | "bn-BD";

function recognizerType(): (new () => Recognizer) | undefined {
    const browser = window as unknown as Record<
        string,
        (new () => Recognizer) | undefined
    >;

    return browser.SpeechRecognition ?? browser.webkitSpeechRecognition;
}

/** Whether this browser can turn speech into text. */
export function canDictate(): boolean {
    return typeof window !== "undefined" && recognizerType() !== undefined;
}

/** Types what is said, reporting the whole text heard so far each time. */
export function useDictation(onText: (spoken: string) => void) {
    const [listening, setListening] = useState(false);
    const [failed, setFailed] = useState(false);
    const recognizer = useRef<Recognizer | null>(null);
    const latest = useRef(onText);
    latest.current = onText;

    useEffect(() => () => recognizer.current?.abort(), []);

    const stop = useCallback(() => recognizer.current?.stop(), []);

    const start = useCallback((language: SpokenLanguage) => {
        const Recognition = recognizerType();

        if (!Recognition) {
            return;
        }

        const recognition = new Recognition();
        recognition.lang = language;
        recognition.interimResults = true;
        recognition.continuous = true;
        recognition.onresult = ({ results }) =>
            latest.current(
                Array.from(results)
                    .map((result) => result[0].transcript)
                    .join(""),
            );
        recognition.onerror = ({ error }) => {
            if (error !== "no-speech" && error !== "aborted") {
                setFailed(true);
            }
        };
        recognition.onend = () => setListening(false);
        recognizer.current = recognition;
        setFailed(false);
        recognition.start();
        setListening(true);
    }, []);

    return { listening, failed, start, stop };
}
