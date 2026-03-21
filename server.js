require('dotenv').config();
const express = require('express');
const session = require('express-session');
const { google } = require('googleapis');
const path = require('path');

const app = express();
const PORT = process.env.PORT || 3000;

// ─── Session ────────────────────────────────────────────────────────────────
app.use(session({
  secret: process.env.SESSION_SECRET || 'change-this-in-production',
  resave: false,
  saveUninitialized: false,
  cookie: { secure: process.env.NODE_ENV === 'production', maxAge: 24 * 60 * 60 * 1000 }
}));

app.use(express.static(path.join(__dirname, 'public')));

// ─── OAuth2 Client ───────────────────────────────────────────────────────────
function getOAuthClient() {
  return new google.auth.OAuth2(
    process.env.GOOGLE_CLIENT_ID,
    process.env.GOOGLE_CLIENT_SECRET,
    process.env.REDIRECT_URI || 'https://www.powernoshbillcheck.com/auth/callback'
  );
}

// ─── Routes ─────────────────────────────────────────────────────────────────

// Home page
app.get('/', (req, res) => {
  res.sendFile(path.join(__dirname, 'public', 'index.html'));
});

// Start Google OAuth flow
app.get('/auth/google', (req, res) => {
  const client = getOAuthClient();
  const url = client.generateAuthUrl({
    access_type: 'offline',
    prompt: 'consent',
    scope: ['https://www.googleapis.com/auth/gmail.readonly']
  });
  res.redirect(url);
});

// Google OAuth callback
app.get('/auth/callback', async (req, res) => {
  const { code, error } = req.query;

  if (error) {
    return res.redirect('/?error=access_denied');
  }

  try {
    const client = getOAuthClient();
    const { tokens } = await client.getToken(code);
    req.session.tokens = tokens;
    res.redirect('/bills');
  } catch (err) {
    console.error('OAuth callback error:', err.message);
    res.redirect('/?error=auth_failed');
  }
});

// Fetch and display bills
app.get('/bills', async (req, res) => {
  if (!req.session.tokens) {
    return res.redirect('/');
  }

  try {
    const client = getOAuthClient();
    client.setCredentials(req.session.tokens);

    // Auto-refresh expired token
    client.on('tokens', (newTokens) => {
      req.session.tokens = { ...req.session.tokens, ...newTokens };
    });

    const gmail = google.gmail({ version: 'v1', auth: client });

    // Search for bill/invoice/statement emails
    const { data: list } = await gmail.users.messages.list({
      userId: 'me',
      q: 'subject:bill OR subject:invoice OR subject:statement OR subject:electricity OR subject:power OR subject:"utility bill" newer_than:6m',
      maxResults: 25
    });

    const messages = list.messages || [];

    // Fetch metadata for each message
    const bills = await Promise.all(
      messages.map(async (msg) => {
        const { data } = await gmail.users.messages.get({
          userId: 'me',
          id: msg.id,
          format: 'metadata',
          metadataHeaders: ['Subject', 'From', 'Date']
        });

        const headers = data.payload.headers;
        const get = (name) => headers.find(h => h.name === name)?.value || '';

        return {
          id: msg.id,
          subject: get('Subject'),
          from: get('From'),
          date: get('Date'),
          snippet: data.snippet
        };
      })
    );

    res.json({ success: true, count: bills.length, bills });
  } catch (err) {
    console.error('Gmail fetch error:', err.message);
    if (err.code === 401) {
      req.session.destroy();
      return res.redirect('/?error=session_expired');
    }
    res.status(500).json({ success: false, error: 'Failed to fetch emails' });
  }
});

// Sign out
app.get('/logout', (req, res) => {
  req.session.destroy();
  res.redirect('/');
});

// Health check endpoint for CloudPanel
app.get('/health', (req, res) => {
  res.json({ status: 'ok', timestamp: new Date().toISOString() });
});

// ─── Start ───────────────────────────────────────────────────────────────────
app.listen(PORT, () => {
  console.log(`PowerNosh Bill Check running on port ${PORT}`);
});
