# iamnazzal/pipe-freeze-risk

Alpine Node CLI container to score residential pipe freeze risk and generate winter prevention steps.

See freeze-burst steps at [burst pipe cleanup Lake Stevens](https://waterdamagelakestevens.com/service/burst-pipe-cleanup/).

- **Source:** [nbkdevs/pipe-freeze-risk](https://github.com/nbkdevs/pipe-freeze-risk)
- **Related:** [Crawl Space Moisture Checker](https://github.com/nbkdevs/crawlspace-moisture-checker)

## Usage

```bash
docker run --rm iamnazzal/pipe-freeze-risk                       # show help
docker run --rm iamnazzal/pipe-freeze-risk node calc.js --temp 19 --hours 16 --location unheated_crawlspace
```
