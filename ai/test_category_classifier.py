import unittest

from category_classifier import classify_category, mean_embedding


class CategoryClassifierTests(unittest.TestCase):
    def test_multiple_photo_angles_combine_into_one_normalized_embedding(self):
        combined = mean_embedding([[1, 0], [0, 1]])

        self.assertAlmostEqual(float(combined[0]), 0.7071, places=4)
        self.assertAlmostEqual(float(combined[1]), 0.7071, places=4)

    def test_weighted_nearest_neighbors_suggest_category(self):
        result = classify_category(
            [1, 0],
            [
                {"item_id": "1", "category": "Electronics", "embedding": [1, 0]},
                {"item_id": "2", "category": "Electronics", "embedding": [0.9, 0.1]},
                {"item_id": "3", "category": "Books & School Supplies", "embedding": [0.1, 0.9]},
            ],
        )

        self.assertEqual(result["category"], "Electronics")
        self.assertEqual(result["neighbors"], 3)
        self.assertGreater(result["vote_share_percent"], 50)

    def test_multiple_photos_from_one_report_do_not_increase_its_vote(self):
        result = classify_category(
            [1, 0],
            [
                {"item_id": "1", "category": "Electronics", "embedding": [1, 0]},
                {"item_id": "1", "category": "Electronics", "embedding": [0.99, 0.01]},
                {"item_id": "2", "category": "Books & School Supplies", "embedding": [0.8, 0.2]},
            ],
        )

        self.assertEqual(result["neighbors"], 2)

    def test_returns_no_suggestion_when_all_examples_are_dissimilar(self):
        result = classify_category(
            [1, 0],
            [{"item_id": "1", "category": "Keys", "embedding": [-1, 0]}],
        )

        self.assertIsNone(result)


if __name__ == "__main__":
    unittest.main()
