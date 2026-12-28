# frozen_string_literal: true
require "minitest/autorun"
require_relative "../lib/pipe_freeze_risk"

class PipeFreezeRiskTest < Minitest::Test
  def test_sub20_uninsulated_crawlspace_is_critical
    r = PipeFreezeRisk.assess(temp_f: 15, duration_hours: 18, location: :unheated_crawlspace, material: :copper, insulated: false)
    assert_equal "Critical", r[:risk_band]
    assert r[:risk_score] >= 75
  end
end
