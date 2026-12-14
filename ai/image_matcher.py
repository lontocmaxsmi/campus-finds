
import sys
import json
import numpy as np

from pathlib import Path
from PIL import Image
from ai_edge_litert.interpreter import Interpreter

MODEL_PATH = Path(__file__).parent / "mobilenet_v3_small.tflite"


def load_model():
    interpreter = Interpreter(model_content=MODEL_PATH.read_bytes())
    interpreter.allocate_tensors()
    return interpreter


def get_image_embedding(interpreter, image_path):
    image = Image.open(image_path).convert("RGB")
    image = image.resize((224, 224))

    image_array = np.asarray(image, dtype=np.float32)
    image_array = image_array / 255.0
    image_array = np.expand_dims(image_array, axis=0)

    input_details = interpreter.get_input_details()
    output_details = interpreter.get_output_details()

    interpreter.set_tensor(input_details[0]["index"], image_array)
    interpreter.invoke()

    embedding = interpreter.get_tensor(output_details[0]["index"])[0]

    norm = np.linalg.norm(embedding)

    if norm == 0:
        raise ValueError("The model produced an empty embedding.")

    return embedding / norm



if __name__ == "__main__":
    try:
        if len(sys.argv) != 3 or sys.argv[1] != "--manifest":
            raise ValueError("Provide an image manifest.")

        manifest_path = Path(sys.argv[2])
        image_paths = json.loads(manifest_path.read_text(encoding="utf-8"))

        interpreter = load_model()
        embeddings = {}

        for item_id, image_list in image_paths.items():
            if isinstance(image_list, str):
                image_list = [image_list]

            image_embeddings = [
                get_image_embedding(interpreter, image_path)
                for image_path in image_list
            ]

            combined_embedding = np.mean(image_embeddings, axis=0)
            norm = np.linalg.norm(combined_embedding)

            if norm == 0:
                raise ValueError(f"Empty combined embedding for item {item_id}.")

            combined_embedding = combined_embedding / norm
            embeddings[str(item_id)] = combined_embedding.tolist()

        print(json.dumps({"embeddings": embeddings}))

    except Exception as error:
        print(json.dumps({"error": str(error)}))
        sys.exit(1)
