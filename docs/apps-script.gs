/**
 * FreshSupply — Google Apps Script
 * Paste this in your Google Apps Script editor, then deploy as a Web App.
 *
 * Sheet columns (Row 1 = headers, auto-created on first run):
 *   Timestamp | Hotel_ID | Hotel_Name | Contact | Delivery_Date
 *   Items | Subtotal | Transport | Total | Instructions
 */

function doPost(e) {
  try {
    const data   = JSON.parse(e.postData.contents);
    const sheet  = SpreadsheetApp.getActiveSpreadsheet().getActiveSheet();

    // Auto-create header row if sheet is empty
    if (sheet.getLastRow() === 0) {
      sheet.appendRow([
        'Timestamp', 'Hotel_ID', 'Hotel_Name', 'Contact',
        'Delivery_Date', 'Items', 'Subtotal', 'Transport', 'Total', 'Instructions'
      ]);
    }

    sheet.appendRow([
      new Date().toLocaleString('en-IN'),
      data.hotel_id      || '',
      data.hotel_name    || '',
      data.contact       || '',
      data.delivery_date || '',
      data.items         || '',
      data.subtotal      || 0,
      data.transport     || 50,
      data.total         || 0,
      data.instructions  || ''
    ]);

    return ContentService
      .createTextOutput(JSON.stringify({ result: 'success' }))
      .setMimeType(ContentService.MimeType.JSON);

  } catch (err) {
    return ContentService
      .createTextOutput(JSON.stringify({ result: 'error', message: err.message }))
      .setMimeType(ContentService.MimeType.JSON);
  }
}
