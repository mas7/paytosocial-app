/**
 * The Laravel API error envelope:
 * { error: { type, message, code, request_id, details: { errors: { field: [messages] } } } }
 */
interface ErrorEnvelope {
  error?: {
    type?: string;
    message?: string;
    code?: string;
    request_id?: string;
    details?: { errors?: Record<string, string[]> };
  };
  message?: string;
  errors?: Record<string, string[]>;
}

export class ApiError extends Error {
  constructor(
    public readonly status: number,
    message: string,
    public readonly code: string | null,
    public readonly type: string | null,
    public readonly requestId: string | null,
    public readonly fieldErrors: Record<string, string[]>,
  ) {
    super(message);
    this.name = 'ApiError';
  }

  static async fromResponse(response: Response): Promise<ApiError> {
    let body: ErrorEnvelope = {};
    try {
      body = (await response.json()) as ErrorEnvelope;
    } catch {
      // Non-JSON error pages (proxies, timeouts) fall back to the status text.
    }

    const envelope = body.error;
    return new ApiError(
      response.status,
      envelope?.message ?? body.message ?? (response.statusText || 'The request failed.'),
      envelope?.code ?? null,
      envelope?.type ?? null,
      envelope?.request_id ?? response.headers.get('X-Request-ID'),
      envelope?.details?.errors ?? body.errors ?? {},
    );
  }

  static network(): ApiError {
    return new ApiError(0, 'Network error', 'NETWORK_ERROR', null, null, {});
  }

  firstFieldError(): string | undefined {
    return Object.values(this.fieldErrors)[0]?.[0];
  }
}
