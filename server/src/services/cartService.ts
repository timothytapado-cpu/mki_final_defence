/** Cart and price calculation. B2C prices include VAT; B2B adds VAT on top. */
import * as orders from "../repositories/orderRepository.js";
import * as catalog from "../repositories/catalogRepository.js";
import { vatRate, deliveryFee } from "./settingsService.js";
import { notFound } from "../lib/http.js";
import type { Channel } from "../repositories/orderRepository.js";

export async function view(userId: number, ch: Channel) {
  const cartId = await orders.cartIdFor(userId);
  const items = await orders.cartLines(catalog.OFFER_SELECT, ch, cartId);
  const subtotal = items.reduce((s, i) => s + i.quantity * (i.unit_price - i.unit_discount), 0);
  const rate = await vatRate();
  const fee = items.length ? await deliveryFee(ch) : 0;
  const vat = ch === "B2B" ? Math.round(subtotal * rate * 100) / 100 : Math.round((subtotal * rate / (1 + rate)) * 100) / 100;
  const total = subtotal + (ch === "B2B" ? vat : 0) + fee;
  return { channel: ch, items, subtotal, vatRate: rate, vat, vatInclusive: ch === "B2C", deliveryFee: fee, total };
}

async function assertOffer(ch: Channel, offerId: number) {
  if (!(await catalog.findOffer(ch, offerId))) throw notFound("Product not found in your catalog");
}

export async function add(userId: number, ch: Channel, offerId: number, quantity: number) {
  await assertOffer(ch, offerId);
  await orders.addCartLine(await orders.cartIdFor(userId), offerId, quantity, "add");
  return view(userId, ch);
}

export async function setMany(userId: number, ch: Channel, lines: { offerId: number; quantity: number }[]) {
  const cartId = await orders.cartIdFor(userId);
  for (const l of lines.filter((l) => l.quantity > 0)) {
    await assertOffer(ch, l.offerId);
    await orders.addCartLine(cartId, l.offerId, l.quantity, "set");
  }
  return view(userId, ch);
}

export async function setQuantity(userId: number, ch: Channel, cartItemId: number, quantity: number) {
  await orders.setCartLineQty(cartItemId, await orders.cartIdFor(userId), quantity);
  return view(userId, ch);
}

export async function remove(userId: number, ch: Channel, cartItemId: number) {
  await orders.deleteCartLine(cartItemId, await orders.cartIdFor(userId));
  return view(userId, ch);
}

/** Put a past order's items back in the cart; items no longer offered are skipped. */
export async function reorder(userId: number, ch: Channel, items: { offer_id: number; quantity: number; item_name_snapshot: string }[]) {
  const cartId = await orders.cartIdFor(userId);
  const skipped: string[] = [];
  for (const it of items) {
    if (!(await catalog.findOffer(ch, it.offer_id))) { skipped.push(it.item_name_snapshot); continue; }
    await orders.addCartLine(cartId, it.offer_id, it.quantity, "add");
  }
  return { cart: await view(userId, ch), skipped };
}
