# frozen_string_literal: true

module PipeFreezeRisk
  VERSION = "1.0.0"

  LOCATION_WEIGHT = {
    unheated_crawlspace: 28,
    exterior_wall: 25,
    attic: 26,
    unheated_garage: 20,
    interior_heated: 4
  }.freeze

  MATERIAL_WEIGHT = {
    copper: 14,
    galvanized: 14,
    pvc: 11,
    pex: 6
  }.freeze

  def self.assess(temp_f:, duration_hours: 12, location: :unheated_crawlspace, material: :copper, insulated: false, dripping: false)
    loc = location.to_sym
    mat = material.to_sym
    raise ArgumentError, "Unsupported location" unless LOCATION_WEIGHT.key?(loc)
    raise ArgumentError, "Unsupported material" unless MATERIAL_WEIGHT.key?(mat)

    temp_score = if temp_f <= 10 then 48
                 elsif temp_f <= 20 then 38
                 elsif temp_f <= 28 then 24
                 elsif temp_f <= 32 then 12
                 else 0
                 end

    dur_score = duration_hours >= 24 ? 18 : (duration_hours >= 8 ? 10 : 4)
    score = temp_score + dur_score + LOCATION_WEIGHT[loc] + MATERIAL_WEIGHT[mat]
    score -= 14 if insulated
    score -= 12 if dripping
    score = [[score, 0].max, 100].min

    band = score >= 75 ? "Critical" : (score >= 50 ? "High" : (score >= 25 ? "Moderate" : "Low"))
    steps = []
    steps << "Disconnect outdoor hoses and cover exterior spigots." if temp_f <= 32
    steps << "Add foam pipe sleeves or heat tape to exposed #{loc.to_s.tr('_', ' ')} lines." unless insulated
    steps << "Run a slow pencil-thin drip at the farthest faucet on exterior/crawl space runs." if score >= 50 && !dripping
    steps << "Open sink cabinet doors and keep indoor thermostat at 55°F or higher." if score >= 40
    steps << "Locate your main shutoff valve before temperatures drop further." if score >= 25

    {
      risk_score: score,
      risk_band: band,
      prevention_steps: steps,
      disclaimer: "General winter preparedness estimate only. Not a substitute for a licensed plumber."
    }
  end
end
