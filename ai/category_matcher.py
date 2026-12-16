import json
import sys
from pathlib import Path

from category_classifier import classify_category
from image_matcher import get_image_embedding, load_model


def classify_manifest(manifest):
    interpreter = load_model()
    query_embedding = get_image_embedding(interpreter, manifest["query"])
    examples = []

    for reference in manifest["references"]:
        embeddings = [
            get_image_embedding(interpreter, image_path)
            for image_path in reference["images"]
        ]
        if not embeddings:
            continue

        combined_embedding = embeddings[0].copy()
        for embedding in embeddings[1:]:
            combined_embedding += embedding

        norm = float((combined_embedding**2).sum()) ** 0.5
        if norm == 0:
            continue

        examples.append({
            "item_id": reference["item_id"],
            "category": reference["category"],
            "embedding": (combined_embedding / norm).tolist(),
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
