from collections import defaultdict

import numpy as np


def mean_embedding(embeddings):
    vectors = np.asarray(embeddings, dtype=np.float64)
    if vectors.ndim != 2 or vectors.shape[0] == 0 or not np.isfinite(vectors).all():
        raise ValueError("At least one valid image embedding is required.")

    combined = np.mean(vectors, axis=0)
    norm = np.linalg.norm(combined)
    if norm == 0:
        raise ValueError("The combined image embedding is empty.")
    return combined / norm


def classify_category(query_embedding, examples, neighbors=3):
    query = np.asarray(query_embedding, dtype=np.float64).reshape(-1)
    if query.size == 0 or not np.isfinite(query).all():
        raise ValueError("The query image embedding is invalid.")

    query_norm = np.linalg.norm(query)
    if query_norm == 0:
        raise ValueError("The query image embedding is empty.")
    query = query / query_norm

    best_by_item = {}
    for example in examples:
        item_id = str(example.get("item_id", "")).strip()
        category = str(example.get("category", "")).strip()
        embedding = np.asarray(example.get("embedding", []), dtype=np.float64).reshape(-1)

        if not item_id or not category:
            continue
        if embedding.size != query.size or not np.isfinite(embedding).all():
            raise ValueError("A reference image embedding is invalid.")

        embedding_norm = np.linalg.norm(embedding)
        if embedding_norm == 0:
            continue

        similarity = float(np.dot(query, embedding / embedding_norm))
        existing = best_by_item.get(item_id)
        if existing is None or similarity > existing["similarity"]:
            best_by_item[item_id] = {
                "category": category,
                "similarity": similarity,
            }

    nearest = sorted(
        best_by_item.values(),
        key=lambda result: (-result["similarity"], result["category"]),
    )[:neighbors]

    if not nearest or nearest[0]["similarity"] <= 0:
        return None

    category_votes = defaultdict(float)
    for result in nearest:
        category_votes[result["category"]] += max(0.0, result["similarity"])

    total_vote_weight = sum(category_votes.values())
    category = min(
        category_votes,
        key=lambda label: (-category_votes[label], label),
    )

    return {
        "category": category,
        "vote_share_percent": round(100 * category_votes[category] / total_vote_weight),
        "nearest_similarity_percent": round(
            100 * max(0.0, min(1.0, nearest[0]["similarity"]))
        ),
        "neighbors": len(nearest),
    }
