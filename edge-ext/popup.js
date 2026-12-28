const LOC = { unheated_crawlspace: 28, exterior_wall: 25, attic: 26, unheated_garage: 20, interior_heated: 4 };
const MAT = { copper: 14, galvanized: 14, pvc: 11, pex: 6 };
function run() {
  const temp = Number(document.getElementById("temp").value || 32);
  const hrs = Number(document.getElementById("hrs").value || 12);
  const loc = document.getElementById("loc").value;
  const mat = document.getElementById("mat").value;
  const ins = document.getElementById("ins").checked;
  const drip = document.getElementById("drip").checked;
  const tScore = temp <= 10 ? 48 : temp <= 20 ? 38 : temp <= 28 ? 24 : temp <= 32 ? 12 : 0;
  const dScore = hrs >= 24 ? 18 : hrs >= 8 ? 10 : 4;
  let score = tScore + dScore + LOC[loc] + MAT[mat] - (ins ? 14 : 0) - (drip ? 12 : 0);
  score = Math.max(0, Math.min(100, score));
  const band = score >= 75 ? "Critical" : score >= 50 ? "High" : score >= 25 ? "Moderate" : "Low";
  const steps = [];
  if (temp <= 32) steps.push("Disconnect outdoor hoses and cover exterior spigots.");
  if (!ins) steps.push("Wrap exposed lines with foam sleeves or UL-listed heat tape.");
  if (score >= 50 && !drip) steps.push("Run a slow drip on the farthest faucet on exposed runs.");
  if (score >= 40) steps.push("Open vanity/sink cabinets and keep indoor thermostat at 55°F+.");
  if (steps.length === 0) steps.push("Low freeze risk right now; monitor overnight low forecasts.");
  document.getElementById("out").innerHTML =
    '<div class="head"><span class="score">' + score + '/100</span><span class="band ' + band + '">' + band + ' Risk</span></div>' +
    '<ul>' + steps.map(s => '<li>' + s + '</li>').join('') + '</ul>' +
    '<div class="disc">General winter preparedness estimate only. Not a substitute for a licensed plumber.</div>';
}
["temp","hrs","loc","mat","ins","drip"].forEach(id => {
  document.getElementById(id).addEventListener("input", run);
  document.getElementById(id).addEventListener("change", run);
});
run();
