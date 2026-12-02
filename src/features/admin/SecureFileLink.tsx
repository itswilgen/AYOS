import { usePrivateFile } from "../../lib/files/usePrivateFile";

/** "Open securely" for private files in the admin console (ID documents, dispute evidence). */
export default function SecureFileLink({ path, fileName }: { path: string; fileName: string }) {
  const { busy, error, open } = usePrivateFile();

  return (
    <>
      <button type="button" className="admin-doc-open" disabled={busy} onClick={() => void open(path, fileName)}>
        {busy ? "Opening…" : "Open securely"}
      </button>
      {error && (
        <small className="admin-doc-error" role="alert">
          {error}
        </small>
      )}
    </>
  );
}
