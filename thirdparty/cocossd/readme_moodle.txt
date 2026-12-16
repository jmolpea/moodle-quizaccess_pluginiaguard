COCO-SSD object detection model (TensorFlow.js models)
======================================================

What it is
----------
The "lite MobileNet v2" object detection model of the COCO-SSD package of TensorFlow.js models. Pluginia Exam Guard
uses it, when a quiz switches on "Look for a phone or another person", to look for a mobile phone or a second person
in the camera picture during an exam. Everything runs on the device of the user, with the copy of TensorFlow.js that
thirdparty/faceapi already contains: no picture is sent to any third party because of this model.

Version: the model served for @tensorflow-models/coco-ssd 2.2.2 (ssdlite_mobilenet_v2)
Licence: Apache License 2.0 (see LICENSE)
Source:  https://github.com/tensorflow/tfjs-models/tree/master/coco-ssd
Files:   https://storage.googleapis.com/tfjs-models/savedmodel/ssdlite_mobilenet_v2/

Files
-----
* model.json               graph of the model and list of its weights
* group1-shard1of3.bin     weights
* group1-shard2of3.bin
* group1-shard3of3.bin
* LICENSE                  licence of the TensorFlow.js models repository

Only the model is shipped; the JavaScript of the coco-ssd package is not. amd/src/objects.js runs the model and
reads the two classes that the plugin uses (person and cell phone).

Changes made
------------
The weights are published as 32-bit floats (18 MB in five files). They have been rewritten as 16-bit floats (9 MB in
three files) with the standard "float16" quantization of TensorFlow.js, the one its converter applies with
--quantize_float16 and that the library undoes when it loads the model. The graph, the tensors and their order are
the same. The script is dev/quantize_cocossd.py in the development folder of the plugin (outside this repository,
copied below in "How to upgrade").

SHA-256 of the published files (source of the conversion)
----------------------------------------------------------
3770b2528339b1e3340cb74360e1e40401816b009779aeb8d0cce3a4353ea3a9  model.json
0e7af0f713e98521252321f7f84892c31cefccccec3ac64c84e5065b75ed5646  group1-shard1of5
74cc6cfc2c4510c9cd81b8ad4cebf6f6a8f305119bb365ce0eb96276da38519a  group1-shard2of5
50383033f893eae136392a403e8f70ade5efd90867df5695c4ca5ac640e14f38  group1-shard3of5
d856dc534c780068bbf6c666ce1516df2c8433d87578aa31fcdf197de7058cc2  group1-shard4of5
3d356f1fb6dfca6af78c56db34d9326706d0196e303f9de6b04f236ca79ed309  group1-shard5of5

SHA-256 of the files in this folder
-----------------------------------
b062b9e4e0ab5392d44e76c810041827ddaf943edc6fffd9f2389d4df8ca9fc0  model.json
cb57f1e4085fbd48d49ddb5bd1289ec5a424fee759acfca72bcd4c8572ff43e9  group1-shard1of3.bin
aea168fcbeee853a1c5adfccb98033cf7015973b1d409aa34fb3e724eee392da  group1-shard2of3.bin
189fcf39069eddadc3712885ec2d3fa98427cea2d9c6069d56f0f5e67d9ddfab  group1-shard3of3.bin

How to upgrade
--------------
1. Download model.json and its group1-shardNofM files from the address above into an empty folder.
2. Rewrite the weights: for every float32 tensor with 16 values or more, store the values as little-endian 16-bit
   floats and add "quantization": {"dtype": "float16"} to its entry of the weights manifest; copy the int32 tensors
   and the smaller ones as they are; write the result in files of 4 MB and list them in the manifest.
3. Replace the files of this folder, update the hashes above and the version in thirdpartylibs.xml.
4. Check in a browser that amd/src/objects.js still finds the two outputs of the model (scores with 90 classes and
   boxes with 4 values) and that person is class 0 and cell phone class 76.
