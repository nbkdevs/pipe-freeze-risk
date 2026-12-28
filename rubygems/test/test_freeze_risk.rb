# frozen_string_literal: true

require "minitest/autorun"
require "json"
require "open3"
require "tmpdir"
require_relative "../lib/pipe_freeze_risk"

class PipeFreezeRiskTest < Minitest::Test
  EXE = File.expand_path("../exe/pipe-freeze-risk", __dir__)

  def test_sub20_uninsulated_crawlspace_is_critical
    r = PipeFreezeRisk.assess(temp_f: 15, duration_hours: 18, location: :unheated_crawlspace, material: :copper, insulated: false)
    assert_equal "Critical", r[:risk_band]
    assert r[:risk_score] >= 75
  end

  def test_edge_example_scores_90
    r = PipeFreezeRisk.assess(temp_f: 19, duration_hours: 16)
    assert_equal 90, r[:risk_score]
    assert_equal "Critical", r[:risk_band]
    assert_equal({ temperature: 38, duration: 10, location: 28, material: 14, diameter: 0, wind: 0, insulation: 0, dripping: 0 }, r[:score_breakdown])
  end

  def test_warm_interior_pex_is_low
    r = PipeFreezeRisk.assess(temp_f: 38, duration_hours: 6, location: :interior_heated, material: :pex, insulated: true)
    assert_equal "Low", r[:risk_band]
    assert_nil r[:estimated_hours_to_freeze]
    assert_match(/Not expected to freeze/, r[:freeze_window])
  end

  def test_insulation_and_dripping_lower_score_and_delay_freezing
    bare = PipeFreezeRisk.assess(temp_f: 22, duration_hours: 12)
    foam = PipeFreezeRisk.assess(temp_f: 22, duration_hours: 12, insulation: "foam-one-inch")
    drip = PipeFreezeRisk.assess(temp_f: 22, duration_hours: 12, dripping: true)
    assert_equal bare[:risk_score] - 16, foam[:risk_score]
    assert_equal bare[:risk_score] - 12, drip[:risk_score]
    assert_operator foam[:estimated_hours_to_freeze], :>, bare[:estimated_hours_to_freeze]
    assert_operator drip[:estimated_hours_to_freeze], :>, bare[:estimated_hours_to_freeze]
  end

  def test_legacy_insulated_flag_equals_half_inch_foam
    a = PipeFreezeRisk.assess(temp_f: 12, insulated: true)
    b = PipeFreezeRisk.assess(temp_f: 12, insulation: :foam_half_inch)
    assert_equal a[:risk_score], b[:risk_score]
  end

  def test_colder_freezes_sooner_and_larger_pipes_later
    cold = PipeFreezeRisk.assess(temp_f: -5)[:estimated_hours_to_freeze]
    mild = PipeFreezeRisk.assess(temp_f: 18)[:estimated_hours_to_freeze]
    big = PipeFreezeRisk.assess(temp_f: -5, diameter_in: 1)[:estimated_hours_to_freeze]
    assert_operator cold, :<, mild
    assert_operator big, :>, cold
  end

  def test_heat_cable_prevents_freezing_estimate
    r = PipeFreezeRisk.assess(temp_f: 0, insulation: :heat_cable)
    assert_nil r[:estimated_hours_to_freeze]
  end

  def test_wind_raises_crawlspace_risk_only
    calm = PipeFreezeRisk.assess(temp_f: 22, location: :unheated_garage)
    windy = PipeFreezeRisk.assess(temp_f: 22, location: :unheated_garage, wind_mph: 25)
    attic_windy = PipeFreezeRisk.assess(temp_f: 22, location: :attic, wind_mph: 25)
    attic_calm = PipeFreezeRisk.assess(temp_f: 22, location: :attic)
    assert_equal calm[:risk_score] + 6, windy[:risk_score]
    assert_equal attic_calm[:risk_score], attic_windy[:risk_score]
  end

  def test_prevention_steps_are_prioritized
    r = PipeFreezeRisk.assess(temp_f: 5, duration_hours: 30)
    assert(r[:prevention_steps].any? { |s| s.include?("garden hoses") })
    assert(r[:prevention_steps].any? { |s| s.include?("shutoff") })
    low = PipeFreezeRisk.assess(temp_f: 45, duration_hours: 2, location: :interior_heated, material: :pex, insulation: :foam_one_inch)
    assert_equal 1, low[:prevention_steps].size
  end

  def test_validation
    assert_raises(ArgumentError) { PipeFreezeRisk.assess(temp_f: "cold") }
    assert_raises(ArgumentError) { PipeFreezeRisk.assess(temp_f: -80) }
    assert_raises(ArgumentError) { PipeFreezeRisk.assess(temp_f: 10, duration_hours: 0) }
    assert_raises(ArgumentError) { PipeFreezeRisk.assess(temp_f: 10, location: :roof) }
    assert_raises(ArgumentError) { PipeFreezeRisk.assess(temp_f: 10, material: :lead) }
    assert_raises(ArgumentError) { PipeFreezeRisk.assess(temp_f: 10, insulation: :wool) }
    assert_raises(ArgumentError) { PipeFreezeRisk.assess(temp_f: 10, diameter_in: 2) }
    assert_raises(ArgumentError) { PipeFreezeRisk.assess(temp_f: 10, wind_mph: -1) }
    assert_raises(ArgumentError) { PipeFreezeRisk.assess(temp_f: Float::INFINITY) }
  end

  def test_string_inputs
    r = PipeFreezeRisk.assess(temp_f: "19", duration_hours: "16", location: "Unheated-Crawlspace")
    assert_equal 90, r[:risk_score]
  end

  def test_assess_many
    r = PipeFreezeRisk.assess_many([
      { "name" => "Crawl space", "temp_f" => 15 },
      { name: "Kitchen", temp_f: 15, location: "interior_heated", material: "pex" }
    ])
    assert_equal "Crawl space", r[:highest_risk][:name]
    assert_includes PipeFreezeRisk.format_report(r), "Kitchen"
    assert_raises(ArgumentError) { PipeFreezeRisk.assess_many([]) }
    err = assert_raises(ArgumentError) { PipeFreezeRisk.assess_many([{ name: "Attic", temp_f: 10, location: "moon" }]) }
    assert_includes err.message, "Attic"
  end

  def test_cli_help_and_output
    out, _e, st = Open3.capture3("ruby", EXE, "--help")
    assert st.success?
    assert_includes out, "--insulation"

    out, _e, st = Open3.capture3("ruby", EXE, "--temp", "19", "--hours", "16", "--json")
    assert st.success?
    assert_equal 90, JSON.parse(out)["risk_score"]

    out, _e, st = Open3.capture3("ruby", EXE, "--temp", "19", "--hours", "16")
    assert st.success?
    assert_includes out, "Risk score: 90/100 (Critical)"
  end

  def test_cli_pipes_file
    Dir.mktmpdir do |d|
      f = File.join(d, "pipes.json")
      File.write(f, JSON.generate([{ name: "Crawl space", temp_f: 12 }, { name: "Bath", temp_f: 12, location: "interior_heated" }]))
      out, _e, st = Open3.capture3("ruby", EXE, "--pipes", f)
      assert st.success?
      assert_includes out, "Highest risk: Crawl space"
    end
  end

  def test_cli_errors
    _o, err, st = Open3.capture3("ruby", EXE)
    refute st.success?
    assert_includes err, "--temp is required"
    _o, err, st = Open3.capture3("ruby", EXE, "--temp", "10", "--location", "roof")
    refute st.success?
    assert_includes err, "location must be one of"
  end
end
