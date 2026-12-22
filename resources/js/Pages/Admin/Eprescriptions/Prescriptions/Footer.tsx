export default function Footer({ content }: { content: string }) {
    return (
        <div
            className="ql-editor text-center"
            dangerouslySetInnerHTML={{ __html: content }}
        />
    );
}
