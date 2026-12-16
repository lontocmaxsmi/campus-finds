import json
import sys
from pathlib import Path

from category_classifier import classify_category, mean_embedding
from image_matcher import get_image_embedding, load_model


def classify_manifest(manifest):
    interpreter = load_model()
    query_paths = manifest["query"]
    if isinstance(query_paths, str):
        query_paths = [query_paths]
    query_embedding = mean_embedding([
        get_image_embedding(interpreter, image_path)
        for image_path in query_paths
    ])
    examples = []

    for reference in manifest["references"]:
        embeddings = [
            get_image_embedding(interpreter, image_path)
            for image_path in reference["images"]
        ]
        if not embeddings:
            continue

        examples.append({
            "item_id": reference["item_id"],
            "category": reference["category"],
            "embedding": mean_embedding(embeddings).tolist(),
        })

    return classify_category(query_embedding, examples)


def main():
    if len(sys.argv) != 3 or sys.argv[1] != "--manifest":
        raise ValueError("Provide a category recognition manifest.")

    manifest_path = Path(sys.argv[2])
    manifest = json.loads(manifest_path.read_text(encoding="utf-8"))
    if not isinstance(manifest, dict):
        raise ValueError("The image manifest must be a JSON object.")

    print(json.dumps({"suggestion": classify_manifest(manifest)}))


if __name__ == "__main__":
    try:
        main()
    except Exception as error:
        print(json.dumps({"error": str(error)}))
        sys.exit(1)
