// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Looks at what the browser says about the graphics card, as a hint that the exam runs inside a virtual machine.
 *
 * It is only a hint. A virtual machine can be set up to show the real graphics card, and a computer with graphics
 * acceleration switched off looks like a remote desktop. Only a short word is kept, never the full description.
 *
 * @module     quizaccess_pluginiaguard/environment
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Words that the graphics of virtual machines and remote sessions carry in their name.
const VIRTUAL = ['vmware', 'virtualbox', 'vbox', 'parallels', 'qemu', 'virtio', 'hyper-v', 'svga3d', 'citrix',
    'remote display', 'remotefx', 'vnc'];

// Words of the graphics drawn by the processor: no acceleration, or a remote desktop.
const SOFTWARE = ['swiftshader', 'llvmpipe', 'softpipe', 'basic render', 'software'];

/**
 * Name of the graphics card as the browser gives it, in lower case.
 *
 * @returns {string} Empty when the browser does not say
 */
function renderer() {
    try {
        const canvas = document.createElement('canvas');
        const gl = canvas.getContext('webgl') || canvas.getContext('experimental-webgl');
        if (!gl) {
            return '';
        }
        const info = gl.getExtension('WEBGL_debug_renderer_info');
        const name = info ? gl.getParameter(info.UNMASKED_RENDERER_WEBGL) : gl.getParameter(gl.RENDERER);
        return String(name || '').toLowerCase();
    } catch (error) {
        return '';
    }
}

/**
 * What the graphics card suggests.
 *
 * @returns {{kind: string, tag: string}} Kind is virtual, software or empty; tag is the word that was found
 */
export function graphics() {
    const name = renderer();
    const virtual = VIRTUAL.find((word) => name.includes(word));
    if (virtual) {
        return {kind: 'virtual', tag: virtual.replace(/[^a-z0-9]/g, '')};
    }
    const software = SOFTWARE.find((word) => name.includes(word));
    if (software) {
        return {kind: 'software', tag: software.replace(/[^a-z0-9]/g, '')};
    }
    return {kind: '', tag: ''};
}
