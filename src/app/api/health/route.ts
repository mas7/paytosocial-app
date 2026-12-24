import { NextResponse } from 'next/server';

/**
 * Liveness for the frontend container (the Dockerfile HEALTHCHECK). The Laravel API reports its own
 * health at /up and on the staff Operations page; this only says the Next server is answering.
 */
export function GET() {
  return NextResponse.json({ status: 'ok' }, { headers: { 'Cache-Control': 'no-store' } });
}
