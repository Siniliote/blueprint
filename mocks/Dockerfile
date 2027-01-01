#syntax=docker/dockerfile:1

# hadolint ignore=DL3007
FROM wiremock/wiremock:latest

COPY mocks/provider/mappings/ /home/wiremock/mappings/
COPY mocks/provider/__files/ /home/wiremock/__files/

EXPOSE 8080

CMD ["--global-response-templating", "--verbose"]
