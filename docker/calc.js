"use strict";
const LOC = { unheated_crawlspace: 28, exterior_wall: 25, attic: 26, unheated_garage: 20, interior_heated: 4 };
const MAT = { copper: 14, galvanized: 14, pvc: 11, pex: 6 };

function assessPipeFreeze({ tempF, durationHours = 12, location = "unheated_crawlspace", material = "copper", insulated = false, dripping = false }) {
  if (!(location in LOC)) throw new RangeError("Unsupported location");
  if (!(material in MAT)) throw new RangeError("Unsupported material");
  const tempScore = tempF <= 10 ? 48 : tempF <= 20 ? 38 : tempF <= 28 ? 24 : tempF <= 32 ? 12 : 0;
  const durScore = durationHours >= 24 ? 18 : durationHours >= 8 ? 10 : 4;
  let score = tempScore + durScore + LOC[location] + MAT[material];
  if (insulated) score -= 14;
  if (dripping) score -= 12;
  score = Math.max(0, Math.min(100, score));
  const riskBand = score >= 75 ? "Critical" : score >= 50 ? "High" : score >= 25 ? "Moderate" : "Low";
  const steps = [];
  if (tempF <= 32) steps.push("Disconnect outdoor hoses and insulate exterior spigots.");
  if (!insulated) steps.push("Wrap exposed pipes in foam insulation sleeves or UL-listed heat cable.");
  if (score >= 50 && !dripping) steps.push("Run a slow drip at the farthest faucet on exposed plumbing lines.");
  if (score >= 40) steps.push("Open under-sink cabinets and keep indoor heat at 55°F or above.");
  if (score >= 25) steps.push("Confirm you can reach and turn your main water shutoff valve.");
  if (steps.length === 0) steps.push("Low freeze risk right now; monitor overnight low forecasts.");
  return { riskScore: score, riskBand, preventionSteps: steps, disclaimer: "General winter preparedness estimate only. Not a substitute for a licensed plumber." };
}

if (require.main === module) {
  const args = {};
  for (let i = 2; i < process.argv.length; i++) {
    if (process.argv[i] === "--insulated") args.insulated = true;
    else if (process.argv[i] === "--dripping") args.dripping = true;
    else if (process.argv[i].startsWith("--") && i + 1 < process.argv.length) args[process.argv[i].slice(2)] = process.argv[++i];
  }
  if (args.temp == null) {
    console.log("Usage: node calc.js --temp <F> [--hours 12] [--location unheated_crawlspace] [--material copper] [--insulated] [--dripping]");
    process.exit(1);
  }
  console.log(JSON.stringify(assessPipeFreeze({
    tempF: Number(args.temp),
    durationHours: Number(args.hours || 12),
    location: args.location || "unheated_crawlspace",
    material: args.material || "copper",
    insulated: Boolean(args.insulated),
    dripping: Boolean(args.dripping)
  }), null, 2));
}

module.exports = { assessPipeFreeze };
