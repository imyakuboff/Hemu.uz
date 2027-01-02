package uz.yogo.core;

import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.util.Map;
import org.json.JSONException;
import org.json.JSONObject;

/** Yogo API mijozi. Faqat fon oqimida chaqiriladi. */
public final class Api {
    private final String base;
    private volatile String token = "";
    private volatile String lang = "uz";

    public Api(String base) { this.base = base.replaceAll("/+$", ""); }

    public String getBase() { return base; }
    public String getToken() { return token; }
    public void setToken(String t) { token = t == null ? "" : t; }
    public void setLang(String l) { lang = l; }

    public Object call(String method, String path, JSONObject body) throws ApiException {
        return send(method, "/api/v1" + path, "application/json", body == null ? null : utf(body.toString()));
    }

    /** Surat yuborish: hujjat yoki topshirish surati. */
    public Object upload(String path, byte[] jpeg, Map<String, String> fields) throws ApiException {
        return upload(path, jpeg, "photo.jpg", "image/jpeg", fields);
    }

    public Object upload(String path, byte[] file, String name, String type, Map<String, String> fields) throws ApiException {
        String mark = "yogo" + Long.toHexString(System.nanoTime());
        ByteArrayOutputStream o = new ByteArrayOutputStream();
        for (Map.Entry<String, String> f : fields.entrySet())
            put(o, utf("--" + mark + "\r\nContent-Disposition: form-data; name=\"" + f.getKey() + "\"\r\n\r\n" + f.getValue() + "\r\n"));
        put(o, utf("--" + mark + "\r\nContent-Disposition: form-data; name=\"file\"; filename=\"" + name + "\"\r\nContent-Type: " + type + "\r\n\r\n"));
        put(o, file);
        put(o, utf("\r\n--" + mark + "--\r\n"));
        return send("POST", "/api/v1" + path, "multipart/form-data; boundary=" + mark, o.toByteArray());
    }

    /** Haydovchi joylashuvi Go xizmatiga ketadi. Bo'sh satr - qabul qilindi, aks holda xato kodi. */
    public String position(String rt, double lat, double lng, int heading, boolean mock) {
        HttpURLConnection c = null;
        try {
            c = open("POST", rt + "/position", "application/json");
            c.setDoOutput(true);
            JSONObject j = new JSONObject().put("lat", lat).put("lng", lng).put("heading", heading).put("mock", mock);
            try (OutputStream o = c.getOutputStream()) { o.write(utf(j.toString())); }
            int s = c.getResponseCode();
            if (s == 204) return "";
            String r = read(s >= 400 ? c.getErrorStream() : c.getInputStream()).trim();
            return s >= 400 ? r : new JSONObject(r).optString("error", "");
        } catch (IOException | JSONException e) {
            return "net";
        } finally {
            if (c != null) c.disconnect();
        }
    }

    HttpURLConnection open(String method, String url, String type) throws IOException {
        HttpURLConnection c = (HttpURLConnection) new URL(url).openConnection();
        c.setRequestMethod(method);
        c.setConnectTimeout(10000);
        c.setReadTimeout(25000);
        c.setInstanceFollowRedirects(false); // token boshqa manzilga ketib qolmasin
        c.setRequestProperty("Content-Type", type);
        c.setRequestProperty("X-Lang", lang);
        if (!token.isEmpty()) c.setRequestProperty("Authorization", "Bearer " + token);
        return c;
    }

    private Object send(String method, String path, String type, byte[] body) throws ApiException {
        HttpURLConnection c = null;
        try {
            boolean patch = method.equals("PATCH"); // HttpURLConnection PATCH ni bilmaydi
            c = open(patch ? "POST" : method, base + path, type);
            if (patch) c.setRequestProperty("X-HTTP-Method", "PATCH");
            if (body != null) {
                c.setDoOutput(true);
                try (OutputStream o = c.getOutputStream()) { o.write(body); }
            }
            int s = c.getResponseCode();
            return parse(read(s >= 400 ? c.getErrorStream() : c.getInputStream()));
        } catch (IOException e) {
            throw new ApiException("net", "Internet aloqasi yo'q");
        } finally {
            if (c != null) c.disconnect();
        }
    }

    /** Fayl (ovoz yoki rasm) yuklab olish. */
    public byte[] bytes(String path) throws ApiException {
        HttpURLConnection c = null;
        try {
            c = open("GET", base + path, "text/plain");
            if (c.getResponseCode() != 200) throw new ApiException("not_found", "Topilmadi");
            try (InputStream i = c.getInputStream()) { return all(i).toByteArray(); }
        } catch (IOException e) {
            throw new ApiException("net", "Internet aloqasi yo'q");
        } finally {
            if (c != null) c.disconnect();
        }
    }

    static Object parse(String s) throws ApiException {
        try {
            JSONObject j = new JSONObject(s);
            if (!j.optBoolean("ok")) throw new ApiException(j.optString("error"), j.optString("message", "Xato"));
            return j.opt("data");
        } catch (JSONException e) {
            throw new ApiException("server", "Serverdan noto'g'ri javob keldi");
        }
    }

    private static byte[] utf(String s) { return s.getBytes(StandardCharsets.UTF_8); }
    private static void put(ByteArrayOutputStream o, byte[] b) { o.write(b, 0, b.length); }

    static String read(InputStream in) throws IOException {
        if (in == null) return "";
        try (InputStream i = in) { return all(i).toString("UTF-8"); }
    }

    private static ByteArrayOutputStream all(InputStream i) throws IOException {
        ByteArrayOutputStream o = new ByteArrayOutputStream();
        byte[] b = new byte[8192];
        for (int n; (n = i.read(b)) > 0; ) o.write(b, 0, n);
        return o;
    }
}
