// Startar webbplatsen lokalt i demoläge (port 3001, egen datamapp).
const path = require('path');
process.env.DEMO = '1';
process.env.PORT = process.env.PORT || '3001';
process.env.DATA_DIR = process.env.DATA_DIR || path.join(__dirname, '..', 'data-demo');
require('../server');
