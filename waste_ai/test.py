"""Test bộ phân loại trên máy: python test.py [ngưỡng] (cần classifier.pt và thư mục crops/test)"""
import sys
import torch
from torch.utils.data import DataLoader
import train

ckpt = torch.load("classifier.pt", map_location="cpu")
classes = ckpt["classes"]
model = train.build(len(classes))
model.load_state_dict(ckpt["state"])
data = train.Crops("crops/test", train.EVAL_TF)
assert data.classes == classes, "Các lớp không khớp model"
probs = train.predict_probs(model, DataLoader(data, 32), "cpu")
print("\n".join(train.summarize(probs, torch.tensor(data.targets), [s[0] for s in data.samples],
                                classes, float(sys.argv[1]) if len(sys.argv) > 1 else ckpt["threshold"])))
