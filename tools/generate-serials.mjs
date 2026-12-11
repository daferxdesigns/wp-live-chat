#!/usr/bin/env node
/**
 * Mint WP Live Chat serial numbers.
 *
 *   node tools/generate-serials.mjs                      # 20 serials, 1 year from today
 *   node tools/generate-serials.mjs --count 5            # how many
 *   node tools/generate-serials.mjs --expires 2027-06-30 # fixed expiry day
 *   node tools/generate-serials.mjs --days 730           # term in days from today
 *   node tools/generate-serials.mjs --tier pro           # starter | growth | pro (default growth)
 *   node tools/generate-serials.mjs --check WPLC-XXXXX-XXXXX-XXXXX-XXXXX
 *
 * SECRET and ALPHABET must stay identical to includes/class-wplc-license.php.
 */

import crypto from "node:crypto";
import fs from "node:fs";

const SECRET = "a7f3c1d94e6b8205f14c98d3ab72e6051c8f4d37e9a26b5084fd1c7e3a96b2d4";
const ALPHABET = "23456789ABCDEFGHJKLMNPQRSTUVWXYZ";
const PREFIX = "WPLC";
const EPOCH = Date.UTC(2024, 0, 1);
const DAY = 86400000;
const SIG_LEN = 10;
const MARKER = "1";
const TIERS = { starter: "A", growth: "B", pro: "C" };
const TIER_BY_CODE = { A: "starter", B: "growth", C: "pro" };

function arg(name, fallback) {
  const index = process.argv.indexOf("--" + name);
  if (index === -1 || index + 1 >= process.argv.length) return fallback;
  return process.argv[index + 1];
}

function encode(value, length) {
  let out = "";
  let rest = value;

  for (let i = 0; i < length; i++) {
    out = ALPHABET[rest % 32] + out;
    rest = Math.floor(rest / 32);
  }

  return out;
}

function decode(chars) {
  let value = 0;

  for (const char of chars) {
    const pos = ALPHABET.indexOf(char);
    if (pos === -1) return null;
    value = value * 32 + pos;
  }

  return value;
}

function sign(payload) {
  const raw = crypto.createHmac("sha256", SECRET).update(payload).digest();
  let out = "";

  for (let i = 0; i < SIG_LEN; i++) out += ALPHABET[raw[i] & 31];

  return out;
}

function randomChars(length) {
  const bytes = crypto.randomBytes(length);
  let out = "";

  for (let i = 0; i < length; i++) out += ALPHABET[bytes[i] & 31];

  return out;
}

function serialForDay(dayIndex, tierCode) {
  // 4 day chars + plan marker + plan letter + 4 random chars = 10 signed chars.
  const payload = encode(dayIndex, 4) + MARKER + tierCode + randomChars(4);
  const body = payload + sign(payload);

  return PREFIX + "-" + body.match(/.{5}/g).join("-");
}

function parseDate(value) {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || "");
  if (!match) return null;

  const utc = Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
  if (Number.isNaN(utc)) return null;

  return utc;
}

function label(utc) {
  return new Date(utc).toISOString().slice(0, 10);
}

const check = arg("check", null);

if (check) {
  const code = check.toUpperCase().replace(/[^0-9A-Z]/g, "");
  const body = code.slice(PREFIX.length);
  // New serials carry the plan marker "1" at body position 4; old ones do not.
  const validShape =
    code.length === 24 &&
    code.startsWith(PREFIX) &&
    /^[2-9A-HJ-NP-Z]{4}(?:1[ABC][2-9A-HJ-NP-Z]{14}|[2-9A-HJ-NP-Z]{16})$/.test(body);

  if (!validShape) {
    console.log("INVALID  wrong format");
    process.exit(1);
  }

  const payload = body.slice(0, 10);
  const sig = body.slice(10);

  if (sign(payload) !== sig) {
    console.log("INVALID  signature does not match");
    process.exit(1);
  }

  const days = decode(payload.slice(0, 4));
  const expires = EPOCH + (days + 1) * DAY - 1;
  const expired = expires <= Date.now();
  const tier = MARKER === payload[4] ? TIER_BY_CODE[payload[5]] || "growth" : "pro (legacy, no plan)";

  console.log((expired ? "EXPIRED  " : "VALID    ") + PREFIX + "-" + body.match(/.{5}/g).join("-"));
  console.log("         expires " + label(expires));
  console.log("         plan    " + tier);
  process.exit(expired ? 2 : 0);
}

const count = Math.max(1, parseInt(arg("count", "20"), 10) || 20);
const tierName = String(arg("tier", "growth")).toLowerCase();
const tierCode = TIERS[tierName];

if (!tierCode) {
  console.error("Unknown tier. Use --tier starter, --tier growth or --tier pro.");
  process.exit(1);
}

const days = Math.max(1, parseInt(arg("days", "365"), 10) || 365);
const fixed = parseDate(arg("expires", null));
const expiry = fixed || Date.now() + days * DAY;
const dayIndex = Math.floor((expiry - EPOCH) / DAY);

if (dayIndex < 0) {
  console.error("Expiry is before the 2024-01-01 epoch.");
  process.exit(1);
}

if (dayIndex >= 32 ** 4) {
  console.error("Expiry is beyond the encodable range.");
  process.exit(1);
}

const serials = [];
const seen = new Set();

while (serials.length < count) {
  const serial = serialForDay(dayIndex, tierCode);
  if (seen.has(serial)) continue;
  seen.add(serial);
  serials.push(serial);
}

const expiresOn = label(expiry);
const lines = [
  "# WP Live Chat serial numbers",
  "# Issued:  " + label(Date.now()),
  "# Expires: " + expiresOn + " (all of them)",
  "# Plan:    " + tierName,
  "#",
  "# " + count + " serials, one activation each. Keep this file private.",
  "",
];

serials.forEach((serial, index) => {
  lines.push(String(index + 1).padStart(2, " ") + ".  " + serial);
});

lines.push("");
lines.push("Check any serial:  node tools/generate-serials.mjs --check <serial>");
lines.push("");

const output = lines.join("\n");
fs.writeFileSync("wp-live-chat-serials.txt", output);
console.log(output);
console.log("Wrote wp-live-chat-serials.txt");
