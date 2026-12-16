face-api (@vladmandic/face-api)
===============================

What it is
----------
Face detection and face comparison in the browser, built on TensorFlow.js. Pluginia Exam Guard uses it to count the
faces in the camera pictures of an exam and, when the site allows it, to compare the face in each picture with the
identity picture taken at the start. Everything runs on the device of the user: no picture and no face data is sent
to any third party.

Version: 1.7.15
Licence: MIT (see LICENSE)
Source:  https://github.com/vladmandic/face-api
Package: https://www.npmjs.com/package/@vladmandic/face-api/v/1.7.15

Files kept from the package
---------------------------
* dist/face-api.js                                   -> face-api.js (browser build, unchanged)
* model/tiny_face_detector_model.bin                 -> model/ (face detector)
* model/tiny_face_detector_model-weights_manifest.json
* model/face_landmark_68_tiny_model.bin              -> model/ (landmarks, needed before comparing)
* model/face_landmark_68_tiny_model-weights_manifest.json
* model/face_recognition_model.bin                   -> model/ (face descriptor, loaded only if comparing is on)
* model/face_recognition_model-weights_manifest.json
* LICENSE

Nothing else from the package is shipped: no Node builds, no source maps and no other models (age, gender,
expression, SSD MobileNet). No file has been modified.

How it is loaded
----------------
The browser build is not an AMD module and contains its own "define" checks, which clash with the RequireJS loader
of Moodle. For that reason amd/src/face.js loads it with a plain script tag inside a hidden helper frame of the same
origin, and talks to it through the frame's window. The files are served from the plugin folder; nothing is
downloaded from other servers.

How to upgrade
--------------
1. npm pack @vladmandic/face-api@NEWVERSION and unpack it in a temporary folder.
2. Copy the files listed above over the ones in this folder, keeping the names.
3. Update the version in this file and in thirdpartylibs.xml (plugin root).
4. Test the camera check and the face comparison in the secure exam page with Chrome, Edge and Firefox.

SHA-256 of the files of version 1.7.15
--------------------------------------
0160f7af3a8c78cece45c7ecc765383bad74becfd438bb787cdd627b2d6f2cf6  face-api.js
b7503ce7df31039b1c43316a9b865cab6a70dd748cc602d3fa28b551503c3871  model/tiny_face_detector_model.bin
b98e9f2f7da76f8a6dda9741a36ed485b224b889d552de2b2c1bb16217f67bfc  model/face_landmark_68_tiny_model.bin
b413e420d6840b2775fba32008db6f3cddb07d485967fb42cfcf379c16a8c589  model/face_recognition_model.bin
