FROM golang:1.25 AS build
WORKDIR /src
COPY realtime .
RUN CGO_ENABLED=0 go build -o /yogo-realtime .
FROM alpine:3.22
COPY --from=build /yogo-realtime /yogo-realtime
CMD ["sh", "-c", "until [ -f \"$YOGO_ENV\" ]; do sleep 1; done; exec /yogo-realtime"]
