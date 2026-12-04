/**
 * Controller for payment-provider webhooks (system-to-system, no user session).
 * Each request must carry an HMAC-SHA256 signature of the raw body in X-Gateway-Signature.
 */
import { Router } from "express";
import * as gateway from "../services/gatewayService.js";

export const gatewayController = Router();

gatewayController.post("/webhooks/:provider", async (req, res) => {
  res.json(await gateway.handleWebhook(req.params.provider, req.rawBody, req.get("x-gateway-signature") ?? undefined, req.body));
});
