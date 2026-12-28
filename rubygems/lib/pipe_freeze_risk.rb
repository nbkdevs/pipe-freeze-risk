# frozen_string_literal: true

# Pipe Freeze Risk Calculator (Ruby).
#
# Scores residential pipe freeze risk (0-100) from outdoor temperature, cold-snap
# duration, pipe location, material, diameter, insulation and mitigation, and
# estimates a time-to-freeze window with prevention steps.
#
# Basis: pipes in unheated spaces commonly freeze when outdoor temperatures stay
# at or below about 20°F for several hours (guidance cited by the Insurance
# Institute for Business & Home Safety and university extension services).
# Time-to-freeze uses a lumped cooling model: water cools from ~50°F toward the
# surrounding air temperature, then releases latent heat while freezing. It is a
# planning estimate, not a measurement.
module PipeFreezeRisk
  VERSION = "1.0.0"

  # location => [risk weight, exposure factor for time-to-freeze, label, default share of outdoor cold reaching the pipe]
  LOCATIONS = {
    unheated_crawlspace: [28, 0.85, "Unheated crawl space"],
    exterior_wall: [25, 0.80, "Exterior wall cavity"],
    attic: [26, 0.90, "Unheated attic"],
    unheated_garage: [20, 0.90, "Unheated garage"],
    mobile_home_belly: [30, 0.95, "Mobile home belly / underbelly"],
    interior_heated: [4, 0.25, "Interior heated space"]
  }.freeze

  # material => [risk weight, thermal factor (higher = slower heat loss), label]
  MATERIALS = {
    copper: [14, 1.00, "Copper"],
    galvanized: [14, 1.05, "Galvanized steel"],
    pvc: [11, 1.20, "PVC / CPVC"],
    pex: [6, 1.25, "PEX"]
  }.freeze

  INSULATION_LEVELS = {
    none: [0, 1.0, "No insulation"],
    foam_half_inch: [10, 2.2, "1/2 in foam sleeve"],
    foam_one_inch: [16, 3.2, "1 in foam sleeve"],
    heat_cable: [20, 4.0, "UL-listed heat cable + insulation"]
  }.freeze

  DIAMETERS = { half: 0.5, three_quarter: 0.75, one: 1.0 }.freeze

  WATER_START_F = 50.0
  FREEZE_F = 32.0
  DISCLAIMER = "General winter preparedness estimate only. Not a substitute for a licensed plumber."

  class << self
    # Assess freeze risk.
    #
    # temp_f:          outdoor (or surrounding) temperature in °F, -60..120
    # duration_hours:  how long the cold snap lasts, > 0
    # location:        one of LOCATIONS
    # material:        one of MATERIALS
    # insulated:       legacy flag; true == :foam_half_inch
    # insulation:      one of INSULATION_LEVELS (overrides insulated)
    # dripping:        a faucet on the line is dripping
    # diameter_in:     0.5 (default), 0.75 or 1.0; larger pipes hold more water and freeze more slowly
    # wind_mph:        wind speed; matters for crawl spaces, garages and mobile homes
    def assess(temp_f:, duration_hours: 12, location: :unheated_crawlspace, material: :copper,
               insulated: false, insulation: nil, dripping: false, diameter_in: 0.5, wind_mph: 0)
      temp = number(temp_f, "temp_f")
      raise ArgumentError, "temp_f must be between -60 and 120" unless temp.between?(-60, 120)
      hours = number(duration_hours, "duration_hours")
      raise ArgumentError, "duration_hours must be greater than 0 and at most 720" unless hours.positive? && hours <= 720
      wind = number(wind_mph, "wind_mph")
      raise ArgumentError, "wind_mph must be between 0 and 150" unless wind.between?(0, 150)
      dia = number(diameter_in, "diameter_in")
      raise ArgumentError, "diameter_in must be 0.5, 0.75 or 1" unless DIAMETERS.value?(dia)

      loc = key(location)
      mat = key(material)
      raise ArgumentError, "location must be one of: #{LOCATIONS.keys.join(', ')}" unless LOCATIONS.key?(loc)
      raise ArgumentError, "material must be one of: #{MATERIALS.keys.join(', ')}" unless MATERIALS.key?(mat)
      ins = insulation.nil? ? (truthy(insulated) ? :foam_half_inch : :none) : key(insulation)
      raise ArgumentError, "insulation must be one of: #{INSULATION_LEVELS.keys.join(', ')}" unless INSULATION_LEVELS.key?(ins)
      dripping = truthy(dripping)

      breakdown = score_breakdown(temp, hours, loc, mat, ins, dripping, dia, wind)
      score = breakdown.values.sum.clamp(0, 100)
      band = band_for(score)
      freeze = time_to_freeze(temp, loc, mat, ins, dripping, dia, wind)

      {
        inputs: {
          temp_f: temp, duration_hours: hours, location: loc, material: mat,
          insulation: ins, dripping: dripping, diameter_in: dia, wind_mph: wind
        },
        location_label: LOCATIONS[loc][2],
        material_label: MATERIALS[mat][2],
        insulation_label: INSULATION_LEVELS[ins][2],
        risk_score: score,
        risk_band: band,
        score_breakdown: breakdown,
        estimated_hours_to_freeze: freeze,
        freeze_window: freeze_window(freeze, hours),
        prevention_steps: steps(temp, score, loc, ins, dripping, freeze, hours),
        disclaimer: DISCLAIMER
      }
    end

    # Assess several pipes (e.g. crawl space line, garage line) and summarise the worst.
    def assess_many(pipes)
      raise ArgumentError, "pipes must be a non-empty array" unless pipes.is_a?(Array) && !pipes.empty?

      results = pipes.each_with_index.map do |p, i|
        raise ArgumentError, "pipe #{i + 1} must be a hash of inputs" unless p.is_a?(Hash)

        h = p.each_with_object({}) { |(k, v), acc| acc[k.to_sym] = v }
        name = h.delete(:name) || "Pipe #{i + 1}"
        begin
          { name: name.to_s, assessment: assess(**h) }
        rescue ArgumentError => e
          raise ArgumentError, "#{name}: #{e.message}"
        end
      end
      worst = results.max_by { |r| r[:assessment][:risk_score] }
      {
        pipes: results,
        highest_risk: { name: worst[:name], risk_score: worst[:assessment][:risk_score], risk_band: worst[:assessment][:risk_band] },
        disclaimer: DISCLAIMER
      }
    end

    def format_report(result)
      return format_many(result) if result.key?(:pipes)

      i = result[:inputs]
      out = []
      out << "Pipe Freeze Risk Assessment"
      out << format("Conditions: %s°F for %s h, %s, %s, %s%s", fmt(i[:temp_f]), fmt(i[:duration_hours]),
                    result[:location_label], result[:material_label], result[:insulation_label],
                    i[:dripping] ? ", faucet dripping" : "")
      out << "Risk score: #{result[:risk_score]}/100 (#{result[:risk_band]})"
      out << "Breakdown:  " + result[:score_breakdown].map { |k, v| "#{k.to_s.tr('_', ' ')} #{v >= 0 ? '+' : ''}#{v}" }.join(", ")
      out << "Time to freeze: #{result[:freeze_window]}"
      out << ""
      out << "Prevention steps:"
      result[:prevention_steps].each_with_index { |s, n| out << "  #{n + 1}. #{s}" }
      out << ""
      out << result[:disclaimer]
      out.join("\n")
    end

    private

    def format_many(result)
      out = ["Pipe Freeze Risk Assessment - #{result[:pipes].size} pipes"]
      result[:pipes].each do |p|
        a = p[:assessment]
        out << format("  %-28s %3d/100  %-9s %s", p[:name], a[:risk_score], a[:risk_band], a[:freeze_window])
      end
      h = result[:highest_risk]
      out << "Highest risk: #{h[:name]} (#{h[:risk_score]}/100, #{h[:risk_band]})"
      out << result[:disclaimer]
      out.join("\n")
    end

    def score_breakdown(temp, hours, loc, mat, ins, dripping, dia, wind)
      temp_score = if temp <= 10 then 48
                   elsif temp <= 20 then 38
                   elsif temp <= 28 then 24
                   elsif temp <= 32 then 12
                   else 0
                   end
      dur_score = hours >= 24 ? 18 : (hours >= 8 ? 10 : 4)
      dia_score = dia == 0.5 ? 0 : (dia == 0.75 ? -3 : -6)
      wind_score = exposed_to_wind?(loc) ? (wind >= 20 ? 6 : (wind >= 10 ? 3 : 0)) : 0
      {
        temperature: temp_score,
        duration: dur_score,
        location: LOCATIONS[loc][0],
        material: MATERIALS[mat][0],
        diameter: dia_score,
        wind: wind_score,
        insulation: -INSULATION_LEVELS[ins][0],
        dripping: dripping ? -12 : 0
      }
    end

    def exposed_to_wind?(loc)
      %i[unheated_crawlspace unheated_garage mobile_home_belly].include?(loc)
    end

    def band_for(score)
      score >= 75 ? "Critical" : (score >= 50 ? "High" : (score >= 25 ? "Moderate" : "Low"))
    end

    # Returns estimated hours until the pipe freezes, or nil if it will not freeze.
    def time_to_freeze(temp, loc, mat, ins, dripping, dia, wind)
      exposure = LOCATIONS[loc][1]
      exposure *= 1.1 if exposed_to_wind?(loc) && wind >= 15
      exposure = [exposure, 1.0].min
      ambient = 65.0 - exposure * (65.0 - temp) # pipe surroundings vs a 65°F indoors baseline
      ambient = temp if loc != :interior_heated && exposure >= 1.0
      return nil if ambient >= FREEZE_F
      return nil if ins == :heat_cable

      # Hours for a half-inch copper pipe to cool from 50°F and freeze at 0°F ambient ~ 6 h.
      cooling = Math.log((WATER_START_F - ambient) / (FREEZE_F - ambient))
      latent = 144.0 / (FREEZE_F - ambient) * 0.35
      base = (cooling * 2.2 + latent) * 1.0
      factor = MATERIALS[mat][1] * INSULATION_LEVELS[ins][1] * (dia / 0.5)**1.6
      factor *= 1.6 if dripping
      (base * factor).round(1)
    end

    def freeze_window(freeze, hours)
      return "Not expected to freeze at this temperature" if freeze.nil?
      if freeze <= hours
        "May freeze after about #{fmt(freeze)} h, within this #{fmt(hours)} h cold snap"
      else
        "About #{fmt(freeze)} h to freeze, longer than this #{fmt(hours)} h cold snap"
      end
    end

    def steps(temp, score, loc, ins, dripping, freeze, hours)
      s = []
      s << "Disconnect garden hoses and shut off and drain exterior faucets." if temp <= 32
      if ins == :none && loc != :interior_heated
        s << "Add foam pipe insulation (1/2 in or thicker) or UL-listed heat cable to exposed #{LOCATIONS[loc][2].downcase} lines."
      elsif ins == :foam_half_inch && score >= 75
        s << "Upgrade to 1 in foam sleeves or add heat cable on the most exposed sections."
      end
      s << "Seal crawl space vents, gaps and rim-joist openings that let wind reach the pipes." if exposed_to_wind?(loc) && score >= 40
      s << "Let a slow drip run at the faucet farthest from the main on exposed lines." if score >= 50 && !dripping
      s << "Open vanity and sink cabinet doors and keep indoor heat at 55°F or higher." if score >= 40
      s << "Keep the mobile home's underbelly skirt intact and check heat tape is plugged in." if loc == :mobile_home_belly && score >= 40
      s << "Find your main water shutoff valve and make sure everyone in the home can turn it off." if score >= 25
      if freeze && freeze <= hours && score >= 50
        s << "Check exposed pipes during the cold snap; if a tap stops flowing, thaw gently with warm air, never an open flame."
      end
      s << "Low freeze risk right now; keep watching overnight low forecasts." if s.empty?
      s
    end

    def key(v)
      v.to_s.strip.downcase.tr("-", "_").to_sym
    end

    def number(v, name)
      f = Float(v.is_a?(String) ? v.strip : v)
      raise ArgumentError, "#{name} must be a finite number" unless f.finite?

      f
    rescue TypeError
      raise ArgumentError, "#{name} must be a number"
    end

    def truthy(v)
      return v if [true, false].include?(v)
      return false if v.nil?

      %w[1 true yes y on].include?(v.to_s.strip.downcase)
    end

    def fmt(n)
      n = n.to_f
      n == n.round ? n.round.to_s : format("%.1f", n)
    end
  end
end
