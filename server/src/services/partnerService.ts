/** Partner approval and payment-terms rules (Super Admin approves B2B registrations). */
import type { Request } from "express";
import { tx } from "../data/db.js";
import * as biz from "../repositories/businessRepository.js";
import * as access from "../repositories/accessRepository.js";
import { audit, notify } from "./auditService.js";
import { bad, notFound } from "../lib/http.js";

export async function reviewApplication(req: Request, applicationId: number, decision: "approved" | "rejected", reason: string, dueDays: number) {
  await tx(async (c) => {
    const a = await biz.getApplication(applicationId, c);
    if (!a) throw notFound();
    if (a.status !== "pending") throw bad("This application was already reviewed");
    await biz.reviewApplication(c, a.application_id, decision, req.user!.id, reason);
    await access.setUserStatus(a.user_id, decision === "approved" ? "active" : "rejected", c);
    if (decision === "approved") {
      await biz.replaceActiveTerm(c, a.business_id, dueDays, req.user!.id);
      await notify(c, a.user_id, "Your business account is approved", `Welcome to the MKI partner network. Payment terms: ${dueDays} days after delivery.`, "/b2b");
    } else {
      await notify(c, a.user_id, "Your business application was not approved", reason, "/b2b/status");
    }
    await audit(req, `business.application_${decision}`, { name: "business_applications", key: a.reference }, { reason, dueDays }, "success", c);
  });
}

export async function applicationDetail(id: number) {
  const application = await biz.getApplication(id);
  if (!application) throw notFound();
  const [documents, previous] = await Promise.all([
    biz.applicationDocuments(application.application_id),
    biz.previousApplications(application.business_id, application.application_id),
  ]);
  return { application, documents, previous };
}

/** A partner's own account and application status (works while pending or rejected). */
export async function ownBusinessAccount(userId: number, status: string) {
  const profile = await biz.getBusinessProfile(userId);
  const [applications, term] = await Promise.all([biz.ownApplications(profile?.business_id), biz.activeTerm(profile?.business_id)]);
  return { status, profile, applications, term };
}
