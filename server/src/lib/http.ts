export class HttpError extends Error {
  constructor(public status: number, message: string) {
    super(message);
  }
}
export const bad = (m: string) => new HttpError(400, m);
export const forbidden = (m = "Your role does not authorize this action") => new HttpError(403, m);
export const notFound = (m = "Not found") => new HttpError(404, m);
