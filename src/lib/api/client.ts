const configuredApi = import.meta.env.VITE_API_BASE_URL as string | undefined;
const configuredBackend = import.meta.env.VITE_BACKEND_URL as
  | string
  | undefined;
const backendOrigin = (
  configuredBackend ||
  (configuredApi?.startsWith("http")
    ? new URL(configuredApi).origin
    : window.location.origin)
).replace(/\/+$/, "");
const apiBase = (configuredApi || `${backendOrigin}/api`).replace(/\/+$/, "");

export class ApiError extends Error {
  readonly status: number;
  readonly details: unknown;
  constructor(message: string, status: number, details?: unknown) {
    super(message);
    this.name = "ApiError";
    this.status = status;
    this.details = details;
  }
}

/** Splits a 422 into messages for the form's own fields and the first message for anything else. */
export function validationErrors<F extends string>(
  cause: unknown,
  formFields: readonly F[],
): { fields: Partial<Record<F, string>>; other?: string } {
  if (!(cause instanceof ApiError) || cause.status !== 422) return { fields: {} };
  const details = cause.details as { errors?: Record<string, string[]> } | undefined;
  const fields: Partial<Record<F, string>> = {};
  let other: string | undefined;
  for (const [field, messages] of Object.entries(details?.errors ?? {})) {
    if ((formFields as readonly string[]).includes(field)) fields[field as F] = messages[0];
    else other ??= messages[0];
  }
  return { fields, other };
}

function csrfToken(): string | undefined {
  const entry = document.cookie
    .split("; ")
    .find((cookie) => cookie.startsWith("XSRF-TOKEN="));
  return entry
    ? decodeURIComponent(entry.slice("XSRF-TOKEN=".length))
    : undefined;
}

let csrfRequest: Promise<void> | undefined;
async function ensureCsrfCookie(): Promise<void> {
  if (!csrfRequest) {
    csrfRequest = fetch(`${backendOrigin}/sanctum/csrf-cookie`, {
      credentials: "include",
      headers: { Accept: "application/json" },
    })
      .then(() => undefined)
      .catch((error: unknown) => {
        csrfRequest = undefined;
        throw error;
      });
  }
  await csrfRequest;
}

function messageFrom(payload: unknown): string {
  return typeof payload === "object" &&
    payload !== null &&
    "message" in payload &&
    typeof payload.message === "string"
    ? payload.message
    : "The request could not be completed.";
}

/** What people see when they hit a rate limit (HTTP 429): how long to wait, when the API says so. */
export function tooManyRequestsMessage(retryAfter: string | null): string {
  const seconds = Number(retryAfter);
  return Number.isInteger(seconds) && seconds > 0
    ? `Too many tries. Please wait ${seconds} second${seconds === 1 ? "" : "s"}, then try again.`
    : "Too many tries. Please wait a moment, then try again.";
}

async function request<TResponse>(
  url: string,
  init: RequestInit = {},
): Promise<TResponse> {
  const headers = new Headers(init.headers);
  headers.set("Accept", "application/json");
  if (typeof init.body === "string" && !headers.has("Content-Type"))
    headers.set("Content-Type", "application/json");
  const token = csrfToken();
  if (
    token &&
    init.method &&
    !["GET", "HEAD", "OPTIONS"].includes(init.method.toUpperCase())
  )
    headers.set("X-XSRF-TOKEN", token);
  const response = await fetch(url, {
    ...init,
    credentials: "include",
    headers,
  });
  const payload: unknown =
    response.status === 204
      ? undefined
      : await response.json().catch(() => undefined);
  if (response.status === 429)
    throw new ApiError(tooManyRequestsMessage(response.headers.get("Retry-After")), 429, payload);
  if (!response.ok) {
    const isServerError = response.status >= 500;
    throw new ApiError(
      isServerError
        ? "We couldn’t complete that request. Please try again."
        : messageFrom(payload),
      response.status,
      isServerError ? undefined : payload,
    );
  }
  return payload as TResponse;
}

/** Laravel Sanctum session requests. Passwords and session state never enter browser storage. */
export async function authRequest<TResponse>(
  path: string,
  init: RequestInit = {},
): Promise<TResponse> {
  const method = (init.method || "GET").toUpperCase();
  if (!["GET", "HEAD", "OPTIONS"].includes(method)) await ensureCsrfCookie();
  return request<TResponse>(
    `${backendOrigin}${path.startsWith("/") ? path : `/${path}`}`,
    { ...init, method },
  );
}

/** Typed API boundary for JSON API endpoints. */
export async function apiRequest<TResponse>(
  path: string,
  init: RequestInit = {},
): Promise<TResponse> {
  const method = (init.method || "GET").toUpperCase();
  if (!["GET", "HEAD", "OPTIONS"].includes(method)) await ensureCsrfCookie();
  const endpoint = path.startsWith("/") ? path : `/${path}`;
  return request<TResponse>(`${apiBase}${endpoint}`, { ...init, method });
}

/**
 * Loads a private file (ID documents, dispute evidence) through the signed-in session, like any other API call.
 * Never link to these addresses directly: a bare link in a new tab isn't recognised as the signed-in app.
 */
export async function apiFile(path: string): Promise<Blob> {
  // Photos arrive as full addresses on our own API; anything else is always taken as an API path, so the
  // session is never sent to another site.
  const url = path.startsWith(`${apiBase}/`)
    ? path
    : `${apiBase}${path.startsWith("/") ? path : `/${path}`}`;
  const response = await fetch(url, {
    credentials: "include",
    headers: { Accept: "application/json, */*" },
  });
  if (response.status === 429)
    throw new ApiError(tooManyRequestsMessage(response.headers.get("Retry-After")), 429);
  if (!response.ok) {
    const payload: unknown = await response.json().catch(() => undefined);
    throw new ApiError(
      response.status >= 500
        ? "We couldn’t open that file. Please try again."
        : messageFrom(payload),
      response.status,
    );
  }
  return response.blob();
}

export function backendUrl(path: string): string {
  return `${backendOrigin}${path.startsWith("/") ? path : `/${path}`}`;
}
