import {
    ConfirmButton,
    Empty,
    type Message,
    Notice,
    PageIntro,
    Panel,
    fieldClass,
} from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { patientData, problem, send } from "@/lib/patient-api";
import { cn } from "@/lib/utils";
import { Head } from "@inertiajs/react";
import {
    Bot,
    LoaderCircle,
    Mic,
    MicOff,
    Plus,
    SendHorizontal,
} from "lucide-react";
import { type FormEvent, useEffect, useRef, useState } from "react";

type ChatMessage = { sender: "user" | "ai"; message: string };

type Chat = {
    sessionId: string;
    title: string | null;
    lastMessageAt: string | null;
};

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

const LONGEST_MESSAGE = 2000;

function speechRecognition(): (new () => Recognizer) | undefined {
    const browser = window as unknown as Record<
        string,
        (new () => Recognizer) | undefined
    >;

    return browser.SpeechRecognition ?? browser.webkitSpeechRecognition;
}

export default function Assistant({ available }: { available: boolean }) {
    const text = useText();
    const { t, isBangla, date } = text;
    const [chats, setChats] = useState<Chat[]>([]);
    const [sessionId, setSessionId] = useState<string | null>(null);
    const [messages, setMessages] = useState<ChatMessage[]>([]);
    const [question, setQuestion] = useState("");
    const [waiting, setWaiting] = useState(false);
    const [listening, setListening] = useState(false);
    const [notice, setNotice] = useState<Message>(null);
    const recognizer = useRef<Recognizer | null>(null);
    const end = useRef<HTMLDivElement>(null);

    const loadChats = () =>
        patientData<{ data: Chat[] }>("assistant")
            .then(({ data }) => setChats(data))
            .catch(() => undefined);

    useEffect(() => {
        void loadChats();

        return () => recognizer.current?.abort();
    }, []);

    useEffect(() => {
        end.current?.scrollIntoView({ block: "nearest" });
    }, [messages, waiting]);

    const open = async (chat: Chat) => {
        setNotice(null);

        try {
            const { data } = await patientData<{ data: ChatMessage[] }>(
                `assistant/${chat.sessionId}`,
            );
            setMessages(data);
            setSessionId(chat.sessionId);
        } catch (error) {
            setNotice({
                kind: "bad",
                text: problem(
                    error,
                    text,
                    t("This chat could not be opened.", "এই আলাপ খোলা যায়নি।"),
                ),
            });
        }
    };

    const startNew = () => {
        setMessages([]);
        setSessionId(null);
        setNotice(null);
    };

    const remove = async () => {
        try {
            await send(`assistant/${sessionId}`, {}, "delete");
            startNew();
            await loadChats();
        } catch (error) {
            setNotice({
                kind: "bad",
                text: problem(
                    error,
                    text,
                    t(
                        "This chat could not be deleted.",
                        "এই আলাপ মুছে ফেলা যায়নি।",
                    ),
                ),
            });
        }
    };

    const ask = async (event: FormEvent) => {
        event.preventDefault();
        const message = question.trim();

        if (!message || waiting) {
            return;
        }

        recognizer.current?.stop();
        setWaiting(true);
        setNotice(null);
        setQuestion("");
        setMessages((current) => [...current, { sender: "user", message }]);

        try {
            const { data } = await send<{
                data: { sessionId: string; reply: string };
            }>("assistant", {
                message,
                ...(sessionId ? { sessionId } : {}),
            });
            setSessionId(data.sessionId);
            setMessages((current) => [
                ...current,
                { sender: "ai", message: data.reply },
            ]);
            void loadChats();
        } catch (error) {
            // The question goes back into the box so it need not be typed again.
            setMessages((current) => current.slice(0, -1));
            setQuestion(message);
            setNotice({
                kind: "bad",
                text: problem(
                    error,
                    text,
                    t(
                        "The assistant could not answer right now. Try again in a moment.",
                        "সহকারী এখন উত্তর দিতে পারেনি। একটু পরে আবার চেষ্টা করুন।",
                    ),
                ),
            });
        } finally {
            setWaiting(false);
        }
    };

    const listen = () => {
        if (listening) {
            recognizer.current?.stop();
            return;
        }

        const Recognition = speechRecognition();

        if (!Recognition) {
            return;
        }

        const recognition = new Recognition();
        const before = question ? `${question.trimEnd()} ` : "";

        recognition.lang = isBangla ? "bn-BD" : "en-US";
        recognition.interimResults = true;
        recognition.continuous = true;
        recognition.onresult = ({ results }) =>
            setQuestion(
                (
                    before +
                    Array.from(results)
                        .map((result) => result[0].transcript)
                        .join("")
                ).slice(0, LONGEST_MESSAGE),
            );
        recognition.onerror = ({ error }) => {
            if (error !== "no-speech" && error !== "aborted") {
                setNotice({
                    kind: "bad",
                    text: t(
                        "The microphone could not be used. Allow it in your browser, or type your question.",
                        "মাইক্রোফোন ব্যবহার করা যায়নি। ব্রাউজারে অনুমতি দিন, অথবা প্রশ্নটি লিখুন।",
                    ),
                });
            }
        };
        recognition.onend = () => setListening(false);
        recognizer.current = recognition;
        recognition.start();
        setListening(true);
        setNotice(null);
    };

    const title = t("Health assistant", "স্বাস্থ্য সহকারী");
    const examples = [
        t("I have had a fever for two days", "আমার দুই দিন ধরে জ্বর"),
        t(
            "What should I eat with high blood pressure?",
            "উচ্চ রক্তচাপে কী খাব?",
        ),
        t("When is a headache serious?", "মাথাব্যথা কখন গুরুতর?"),
    ];

    return (
        <AppLayout breadcrumbs={[{ title, href: "/patient/assistant" }]}>
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageIntro icon={Bot} title={title}>
                    {t(
                        "Ask about symptoms or health by typing or speaking. In an emergency call 999.",
                        "লিখে বা বলে উপসর্গ ও স্বাস্থ্য নিয়ে প্রশ্ন করুন। জরুরি অবস্থায় ৯৯৯ নম্বরে কল করুন।",
                    )}
                </PageIntro>

                {!available && (
                    <Notice
                        message={{
                            kind: "bad",
                            text: t(
                                "The assistant is not switched on yet.",
                                "সহকারী এখনো চালু হয়নি।",
                            ),
                        }}
                    />
                )}

                <div className="grid flex-1 gap-6 lg:grid-cols-[minmax(0,1fr)_18rem]">
                    <Panel className="flex min-h-[26rem] flex-col">
                        <div
                            className="grid flex-1 content-start gap-3 overflow-y-auto lg:max-h-[55vh]"
                            aria-live="polite"
                        >
                            {messages.length === 0 && (
                                <div className="grid gap-3">
                                    <Empty>
                                        {t(
                                            "What would you like to know?",
                                            "কী জানতে চান?",
                                        )}
                                    </Empty>
                                    <div className="flex flex-wrap gap-2">
                                        {examples.map((example) => (
                                            <button
                                                key={example}
                                                type="button"
                                                disabled={!available}
                                                onClick={() =>
                                                    setQuestion(example)
                                                }
                                                className="rounded-full border border-input px-3 py-1.5 text-left text-sm text-foreground hover:border-primary disabled:opacity-60"
                                            >
                                                {example}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            )}
                            {messages.map((message, index) => (
                                <p
                                    key={index}
                                    className={cn(
                                        "max-w-[85%] rounded-xl px-4 py-2.5 text-sm break-words whitespace-pre-wrap",
                                        message.sender === "user"
                                            ? "justify-self-end bg-primary text-primary-foreground"
                                            : "justify-self-start bg-muted text-foreground",
                                    )}
                                >
                                    {message.message}
                                </p>
                            ))}
                            {waiting && (
                                <p className="flex items-center gap-2 text-sm text-muted-foreground">
                                    <LoaderCircle
                                        className="size-4 animate-spin"
                                        aria-hidden="true"
                                    />
                                    {t("Thinking…", "ভাবছে…")}
                                </p>
                            )}
                            <div ref={end} />
                        </div>

                        <form onSubmit={ask} className="mt-4 grid gap-2">
                            <Notice message={notice} />
                            <div className="flex items-end gap-2">
                                <textarea
                                    aria-label={t(
                                        "Your question",
                                        "আপনার প্রশ্ন",
                                    )}
                                    className={cn(
                                        fieldClass,
                                        "max-h-40 min-h-11 resize-none",
                                    )}
                                    rows={2}
                                    value={question}
                                    maxLength={LONGEST_MESSAGE}
                                    disabled={!available}
                                    placeholder={
                                        listening
                                            ? t("Listening…", "শুনছি…")
                                            : t(
                                                  "Type your question",
                                                  "আপনার প্রশ্ন লিখুন",
                                              )
                                    }
                                    onChange={(event) =>
                                        setQuestion(event.target.value)
                                    }
                                    onKeyDown={(event) => {
                                        if (
                                            event.key === "Enter" &&
                                            !event.shiftKey &&
                                            !event.nativeEvent.isComposing
                                        ) {
                                            void ask(event);
                                        }
                                    }}
                                />
                                {speechRecognition() && (
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant={
                                            listening
                                                ? "destructive"
                                                : "outline"
                                        }
                                        disabled={!available}
                                        aria-pressed={listening}
                                        aria-label={
                                            listening
                                                ? t(
                                                      "Stop listening",
                                                      "শোনা বন্ধ করুন",
                                                  )
                                                : t(
                                                      "Speak your question",
                                                      "প্রশ্ন বলুন",
                                                  )
                                        }
                                        onClick={listen}
                                    >
                                        {listening ? (
                                            <MicOff
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                        ) : (
                                            <Mic
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                        )}
                                    </Button>
                                )}
                                <Button
                                    type="submit"
                                    size="icon"
                                    disabled={
                                        !available ||
                                        waiting ||
                                        !question.trim()
                                    }
                                    aria-label={t("Send", "পাঠান")}
                                >
                                    <SendHorizontal
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                </Button>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                {t(
                                    "Answers come from an AI and can be wrong. They do not replace a doctor. Do not write your name or phone number.",
                                    "উত্তর এআই দেয়, ভুল হতে পারে। এটি ডাক্তারের বিকল্প নয়। নাম বা ফোন নম্বর লিখবেন না।",
                                )}
                            </p>
                        </form>
                    </Panel>

                    <Panel
                        title={t("Your chats", "আপনার আলাপ")}
                        className="h-fit"
                        action={
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={startNew}
                            >
                                <Plus className="size-4" aria-hidden="true" />
                                {t("New", "নতুন")}
                            </Button>
                        }
                    >
                        {chats.length === 0 ? (
                            <Empty>
                                {t("No chats yet.", "এখনো কোনো আলাপ নেই।")}
                            </Empty>
                        ) : (
                            <ul className="grid max-h-80 gap-1 overflow-y-auto">
                                {chats.map((chat) => (
                                    <li key={chat.sessionId}>
                                        <button
                                            type="button"
                                            aria-pressed={
                                                chat.sessionId === sessionId
                                            }
                                            onClick={() => open(chat)}
                                            className={cn(
                                                "w-full rounded-md px-3 py-2 text-left text-sm hover:bg-muted",
                                                chat.sessionId === sessionId &&
                                                    "bg-muted",
                                            )}
                                        >
                                            <span className="line-clamp-2 text-foreground">
                                                {chat.title}
                                            </span>
                                            {chat.lastMessageAt && (
                                                <span className="text-xs text-muted-foreground">
                                                    {date(chat.lastMessageAt)}
                                                </span>
                                            )}
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                        {sessionId && (
                            <div className="mt-3 border-t border-sidebar-border/70 pt-3">
                                <ConfirmButton
                                    question={t(
                                        "Delete for good?",
                                        "একেবারে মুছবেন?",
                                    )}
                                    onConfirm={remove}
                                >
                                    {t("Delete this chat", "এই আলাপ মুছুন")}
                                </ConfirmButton>
                            </div>
                        )}
                    </Panel>
                </div>
            </div>
        </AppLayout>
    );
}
