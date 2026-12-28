Gem::Specification.new do |spec|
  spec.name          = "pipe_freeze_risk"
  spec.version       = "1.0.0"
  spec.authors       = ["Water Damage Restoration Lake Stevens"]
  spec.email         = ["support@waterdamagelakestevens.com"]
  spec.summary       = "Estimate residential pipe freeze risk and generate winter prevention steps."
  spec.description   = "Scores pipe freeze risk (0-100) from outdoor temperature, cold-snap duration, pipe location, pipe material, and insulation."
  spec.homepage      = "https://waterdamagelakestevens.com/service/burst-pipe-cleanup/"
  spec.license       = "MIT"
  spec.required_ruby_version = ">= 3.0.0"
  spec.metadata["source_code_uri"] = "https://github.com/nbkdevs/pipe-freeze-risk"
  spec.metadata["homepage_uri"] = spec.homepage
  spec.files         = Dir["lib/**/*.rb", "exe/*", "README.md", "LICENSE"]
  spec.bindir        = "exe"
  spec.executables   = ["pipe-freeze-risk"]
  spec.require_paths = ["lib"]
end
