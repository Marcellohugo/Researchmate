"""Jalankan dengan Python 3 dan jsonschema >= 4. Pengujian ini tidak memanggil layanan luar."""

import json
import unittest
from pathlib import Path

from jsonschema import Draft202012Validator


class DiscoveryContracts(unittest.TestCase):
    def setUp(self):
        self.validators = {}
        for name in ("search_openalex", "search_project_documents", "normalize_doi"):
            path = Path(__file__).with_name(f"{name}.schema.json")
            schema = json.loads(path.read_text(encoding="utf-8"))
            Draft202012Validator.check_schema(schema)
            self.validators[name] = Draft202012Validator(schema)

    def test_examples(self):
        for name, validator in self.validators.items():
            for pair in validator.schema["examples"]:
                with self.subTest(tool=name, pair=pair):
                    validator.validate(pair)
                    if name == "search_openalex":
                        out = pair["output"]
                        self.assertCountEqual(out["paper_ids"], [row["id"] for row in out["papers"]])

    def test_prompt_arguments(self):
        for name, validator in self.validators.items():
            key, limit = ("doi", 255) if name == "normalize_doi" else ("query", 500)
            pair = validator.schema["examples"][-1]
            with self.subTest(tool=name):
                validator.validate({**pair, "input": {key: "é" * limit}})
                for invalid in ({}, {key: "abc", "project_id": 1}, {key: 7}, {key: ""},
                                {key: " \t\n"}, {key: "é" * (limit + 1)}):
                    self.assertFalse(validator.is_valid({**pair, "input": invalid}), invalid)

    def test_extra_or_missing_output(self):
        for name, validator in self.validators.items():
            pair = validator.schema["examples"][0]
            with self.subTest(tool=name):
                self.assertFalse(validator.is_valid({"input": pair["input"]}))
                self.assertFalse(validator.is_valid({**pair, "output": {}}))
                self.assertFalse(validator.is_valid({**pair, "output": {**pair["output"], "extra": 1}}))

    def test_paper_shape(self):
        for name in ("search_openalex", "search_project_documents"):
            validator = self.validators[name]
            pair = validator.schema["examples"][0]
            out = pair["output"]
            paper = out["papers"][0]
            with self.subTest(tool=name):
                for change in ({"id": "81"}, {"authors": [1]}, {"extra": None}, {"topic_similarity": "0.9"}):
                    altered = {**out, "papers": [{**paper, **change}]}
                    self.assertFalse(validator.is_valid({**pair, "output": altered}), change)
                if name == "search_openalex":
                    self.assertFalse(validator.is_valid({**pair, "output": {**out, "paper_ids": [81, 81]}}))

    def test_doi_format(self):
        validator = self.validators["normalize_doi"]
        pair = validator.schema["examples"][0]
        for value in ("10.123/abc", "10.1234/ABC", "10.1234/ab c", "10.1234/abc\n", 1):
            self.assertFalse(validator.is_valid({**pair, "output": {"doi": value}}), value)


if __name__ == "__main__":
    unittest.main()
