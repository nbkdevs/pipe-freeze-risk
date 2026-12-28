"use strict";
const test = require("node:test");
const assert = require("node:assert/strict");
const { assessPipeFreeze } = require("./docker/calc.js");

test("15F uninsulated copper in crawlspace is Critical", () => {
  const r = assessPipeFreeze({ tempF: 15, durationHours: 18, location: "unheated_crawlspace", material: "copper", insulated: false });
  assert.equal(r.riskBand, "Critical");
  assert.ok(r.riskScore >= 75);
});

test("38F interior PEX is Low", () => {
  const r = assessPipeFreeze({ tempF: 38, durationHours: 6, location: "interior_heated", material: "pex", insulated: true });
  assert.equal(r.riskBand, "Low");
});
