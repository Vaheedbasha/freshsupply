/**
 * FreshSupply — Google Apps Script (paste into script.google.com, attached to your Orders sheet)
 *
 * What it does
 *   - "Orders" tab: ONE ROW PER ORDER. A new order adds a row; a confirm, edit, delivery or cancellation
 *     changes that same row (found by Order ID), so nothing is duplicated and Status is always current.
 *   - "Messages" tab: what customers write in the Contact form. Never mixed with orders.
 *   - Money is stored as numbers (you can sum and filter it), not as "₹230.00" text.
 *   - Both tabs and their header rows are created the first time they are needed.
 *
 * Set up
 *   1. Open the Google Sheet > Extensions > Apps Script. Replace everything with this file. Save.
 *   2. Deploy > Manage deployments > pencil (edit) > Version: New version > Deploy.
 *      (Use the SAME deployment so the web app URL in includes/config.php does not change.)
 *   3. First time only: Deploy > New deployment > Web app > Execute as: Me, Who has access: Anyone.
 *   4. Your old "Sheet1" is left alone as an archive. New orders go to "Orders".
 */

const ORDER_HEADERS = [
  'Order ID', 'Placed at', 'Customer ID', 'Customer name', 'Phone', 'Delivery date', 'Items',
  'Subtotal', 'Delivery fee', 'Total', 'Payment', 'Payment ref', 'Delivery address', 'Map link',
  'Instructions', 'Status', 'Updated at'
];
const MESSAGE_HEADERS = ['Received at', 'Name', 'Email', 'Phone', 'Subject', 'Message', 'Source'];

function doPost(e) {
  const lock = LockService.getScriptLock();
  lock.waitLock(20000);                       // two orders at the same second must not write over each other
  try {
    const d = JSON.parse(e.postData.contents);
    const ss = SpreadsheetApp.getActiveSpreadsheet();
    if (d.type === 'feedback' || d.action === 'feedback') saveMessage_(ss, d);
    else if (d.order_id) saveOrder_(ss, d);   // anything without an order id is ignored, so no empty rows
    return json_({ result: 'success' });
  } catch (err) {
    return json_({ result: 'error', message: err.message });
  } finally {
    lock.releaseLock();
  }
}

function doGet() {                            // open the web app URL in a browser to check it is alive
  return ContentService.createTextOutput('FreshSupply sheet script is running.');
}

function saveOrder_(ss, d) {
  const sh = tab_(ss, 'Orders', ORDER_HEADERS);
  const payment = d.payment_method === 'razorpay' ? 'Paid online (Razorpay)' : 'Cash on delivery';
  const row = [
    d.order_id, d.placed_at || d.timestamp || '', d.hotel_id || '', d.hotel_name || '', d.contact || '',
    d.delivery_date || '', d.items || '',
    Number(d.subtotal) || 0, Number(d.transport) || 0, Number(d.total) || 0,
    payment, d.payment_id || '', d.address || '', d.map_link || '',
    d.instructions || '', d.status || '', d.timestamp || ''
  ];

  // find this order's row (column A), if it already exists
  let hit = null;
  if (sh.getLastRow() > 1) {
    hit = sh.getRange(2, 1, sh.getLastRow() - 1, 1).createTextFinder(String(d.order_id)).matchEntireCell(true).findNext();
  }
  const r = hit ? hit.getRow() : sh.getLastRow() + 1;
  if (hit) row[1] = sh.getRange(r, 2).getValue() || row[1];          // keep the original "Placed at"

  sh.getRange(r, 5).setNumberFormat('@');                            // phone numbers stay text
  sh.getRange(r, 8, 1, 3).setNumberFormat('"₹"#,##0.00');            // subtotal, delivery fee, total
  sh.getRange(r, 1, 1, row.length).setValues([row]);
}

function saveMessage_(ss, d) {
  const sh = tab_(ss, 'Messages', MESSAGE_HEADERS);
  const r = sh.getLastRow() + 1;
  sh.getRange(r, 3, 1, 2).setNumberFormat('@');
  sh.getRange(r, 1, 1, MESSAGE_HEADERS.length).setValues([[
    d.timestamp || new Date(), d.name || '', d.email || '', d.phone || '', d.subject || '', d.message || '', d.source || ''
  ]]);
}

function tab_(ss, name, headers) {
  let sh = ss.getSheetByName(name);
  if (!sh) sh = ss.insertSheet(name);
  if (sh.getLastRow() === 0) {
    sh.getRange(1, 1, 1, headers.length).setValues([headers])
      .setFontWeight('bold').setBackground('#0E7A3A').setFontColor('#ffffff');
    sh.setFrozenRows(1);
  }
  return sh;
}

function json_(o) {
  return ContentService.createTextOutput(JSON.stringify(o)).setMimeType(ContentService.MimeType.JSON);
}
