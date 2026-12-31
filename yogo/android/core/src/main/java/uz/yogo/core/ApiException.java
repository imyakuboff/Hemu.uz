package uz.yogo.core;

/** Server yoki tarmoq xatosi. code: serverdagi kod, "net" yoki "server". */
public final class ApiException extends Exception {
    public final String code;

    public ApiException(String code, String message) {
        super(message);
        this.code = code;
    }
}
