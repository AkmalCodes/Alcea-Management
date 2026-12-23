"""Tests for forecast.py. Run: python -m pytest forecasting"""

import json
import subprocess
import sys
from pathlib import Path

import forecast

SCRIPT = Path(__file__).with_name("forecast.py")


def test_trend_is_followed_and_values_are_rounded():
    series = [10 + month for month in range(18)]  # steady +1 a month
    result = forecast.run({"periods": 3, "series": {"7": series}})

    values = result["forecasts"]["7"]
    assert result["method"] == "ARIMA(1,1,1)"
    assert len(values) == 3
    assert all(value == round(value, 2) for value in values)
    assert 25 <= values[0] <= 31  # continues roughly where the trend was going (last value 27)


def test_short_series_is_skipped_with_a_reason():
    result = forecast.run({"periods": 3, "min_months": 6, "series": {"1": [5, 6, 7]}})

    assert "1" not in result["forecasts"]
    assert "only 3 months" in result["skipped"]["1"]


def test_forecast_is_never_negative():
    falling = [50 - 4 * month for month in range(12)]  # heading below zero
    values = forecast.run({"periods": 3, "series": {"2": falling}})["forecasts"]["2"]

    assert all(value >= 0 for value in values)


def test_unused_item_forecasts_zero():
    assert forecast.run({"periods": 2, "series": {"3": [0] * 8}})["forecasts"]["3"] == [0.0, 0.0]


def test_script_speaks_json_on_stdin_and_stdout():
    request = {"periods": 2, "series": {"5": [3, 4, 5, 4, 5, 6, 5, 6]}}
    completed = subprocess.run([sys.executable, str(SCRIPT)], input=json.dumps(request),
                               capture_output=True, text=True, check=True)

    output = json.loads(completed.stdout)
    assert len(output["forecasts"]["5"]) == 2


def test_bad_input_gives_an_error_and_exit_code_1():
    completed = subprocess.run([sys.executable, str(SCRIPT)], input="not json", capture_output=True, text=True)

    assert completed.returncode == 1
    assert "not JSON" in json.loads(completed.stdout)["error"]
