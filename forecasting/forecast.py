"""
Monthly demand forecast per item with ARIMA(1,1,1), as in the final-year project.

Reads JSON on stdin and writes JSON on stdout, so Laravel (php artisan forecast:run) and the
demo build can call it without sharing any code:

    in:  {"periods": 3, "min_months": 6,
          "series": {"<item id>": [12.0, 15.5, ...]}}   # monthly usage, oldest first, full months only
    out: {"method": "ARIMA(1,1,1)",
          "forecasts": {"<item id>": [14.2, 14.9, 15.1]},  # the next `periods` months
          "skipped": {"<item id>": "reason"}}

An item with fewer than `min_months` months is skipped: ARIMA needs some history to learn from.
Forecasts are never negative (you cannot use less than nothing) and are rounded to 2 decimals.
"""

import json
import sys
import warnings

import numpy as np

METHOD = "ARIMA(1,1,1)"
ORDER = (1, 1, 1)


def forecast_series(values, periods):
    """Fit ARIMA(1,1,1) on one item's monthly usage and predict the next months."""
    # Imported here so the module (and its input checks) load even where pmdarima is missing.
    from pmdarima.arima import ARIMA

    with warnings.catch_warnings():
        # statsmodels warns about convergence on short or flat series; the forecast is still usable.
        warnings.simplefilter("ignore")
        model = ARIMA(order=ORDER, suppress_warnings=True)
        model.fit(np.asarray(values, dtype=float))
        predicted = model.predict(n_periods=periods)

    return [round(float(value), 2) for value in np.maximum(np.asarray(predicted, dtype=float), 0)]


def run(request):
    periods = int(request.get("periods", 3))
    min_months = int(request.get("min_months", 6))
    forecasts, skipped = {}, {}

    for key, values in request.get("series", {}).items():
        values = [float(value) for value in values]
        if len(values) < min_months:
            skipped[key] = f"only {len(values)} months of usage (needs {min_months})"
            continue
        if all(value == 0 for value in values):
            # Nothing used in any month: the forecast is simply zero, no model needed.
            forecasts[key] = [0.0] * periods
            continue
        try:
            forecasts[key] = forecast_series(values, periods)
        except Exception as error:  # one bad series must not stop the others
            skipped[key] = f"model failed: {error}"

    return {"method": METHOD, "forecasts": forecasts, "skipped": skipped}


def main():
    try:
        request = json.load(sys.stdin)
    except json.JSONDecodeError as error:
        print(json.dumps({"error": f"input is not JSON: {error}"}))
        return 1
    print(json.dumps(run(request)))
    return 0


if __name__ == "__main__":
    sys.exit(main())
